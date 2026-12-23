<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Collection;

class FiscalDocumentViewPresenter
{
    public function __construct(
        protected TaxCalculationService $taxService
    ) {}

    /**
     * @return array<string, string>
     */
    public static function paymentMethodOptions(): array
    {
        return [
            Invoice::METHOD_CASH => 'Efectivo Bolívares (VES)',
            Invoice::METHOD_CASH_USD => 'Efectivo Dólares (USD)',
            Invoice::METHOD_CASH_EUR => 'Efectivo Euros (EUR)',
            Invoice::METHOD_PAGO_MOVIL => 'Pago Móvil',
            Invoice::METHOD_CARD => 'Tarjeta / Punto de Venta',
            Invoice::METHOD_CASHEA => 'Cashea',
            Invoice::METHOD_BINANCE_PAY => 'Binance Pay',
            Invoice::METHOD_TRANSFER => 'Transferencia Bancaria',
            Invoice::METHOD_SPLIT => 'Múltiples Métodos (Pago Mixto)',
        ];
    }

    public static function paymentMethodLabel(string $method): string
    {
        return match ($method) {
            Invoice::METHOD_CASH => '💵 Efectivo (Bolívares)',
            Invoice::METHOD_CASH_USD => '💵 Efectivo ($ USD)',
            Invoice::METHOD_CASH_EUR => '💶 Efectivo (€ EUR)',
            Invoice::METHOD_CARD => '💳 Tarjeta / Punto de Venta',
            Invoice::METHOD_PAGO_MOVIL => '📲 Pago Móvil',
            Invoice::METHOD_CASHEA => '🛍️ Cashea (Cuotas)',
            Invoice::METHOD_BINANCE_PAY => '🪙 Binance Pay (USDT)',
            Invoice::METHOD_TRANSFER => '🏦 Transferencia Bancaria',
            Invoice::METHOD_SPLIT => '🔀 Múltiples Métodos (Pago Mixto)',
            default => strtoupper($method !== '' ? $method : 'N/A'),
        };
    }

    /**
     * Present an Invoice model with complete Venezuelan SENIAT fiscal detail.
     *
     * @return array<string, mixed>
     */
    public function presentInvoice(Invoice $invoice): array
    {
        $invoice->loadMissing(['order.diningTable', 'order.items.product', 'customer', 'cashShift.user']);
        $issuerDefaults = Setting::getFiscalIssuerData();

        $controlNumber = $invoice->control_number ?: ('00-'.str_pad((string) $invoice->id, 8, '0', STR_PAD_LEFT));
        $exchangeRate = (float) ($invoice->exchange_rate ?? 45.5);

        $customerName = $invoice->customer_name ?: ($invoice->customer?->name ?: 'Consumidor Final');
        $customerIdentification = $invoice->customer_identification ?: ($invoice->customer?->identification_number ?: 'V-00000000');
        $customerPhone = $invoice->customer_phone ?: ($invoice->customer?->phone ?: 'N/A');
        $customerAddress = $invoice->customer_address ?: ($invoice->customer?->address ?: 'Caracas, Distrito Capital');

        /** @var array<int, array<string, mixed>>|null $rawItems */
        $rawItems = $invoice->fiscal_data['items_tax_summary'] ?? null;
        if (empty($rawItems) && $invoice->order !== null) {
            $rawItems = $this->mapOrderItems($invoice->order->items);
        }

        $cashShiftLabel = $invoice->cash_shift_id
            ? "Turno #{$invoice->cash_shift_id}".($invoice->cashShift?->user ? " ({$invoice->cashShift->user->name})" : '')
            : 'Sin turno asignado';

        $paymentBank = is_array($invoice->payment_breakdown)
            ? trim((string) ($invoice->payment_breakdown['bank'] ?? ($invoice->payment_breakdown['details']['bank'] ?? '')))
            : '';

        /** @var array<int, array<string, mixed>> $splitRaw */
        $splitRaw = is_array($invoice->payment_breakdown) ? ($invoice->payment_breakdown['payments'] ?? []) : [];
        $splitPayments = array_map(function (array $p): array {
            $method = (string) ($p['method'] ?? '');
            $bank = trim((string) ($p['bank'] ?? ''));

            return [
                'method' => $method,
                'method_label' => self::paymentMethodLabel($method),
                'amount' => round((float) ($p['amount'] ?? 0), 2),
                'reference' => (string) ($p['reference'] ?? ($p['operation_id'] ?? '-')),
                'bank' => $bank !== '' ? $bank : null,
                'change' => round((float) ($p['change'] ?? 0), 2),
            ];
        }, $splitRaw);

        $fiscalData = is_array($invoice->fiscal_data) ? $invoice->fiscal_data : [];
        $emissionModes = Setting::availableFiscalEmissionModes();
        $emissionMode = isset($fiscalData['emission_mode']) && is_string($fiscalData['emission_mode']) && $fiscalData['emission_mode'] !== ''
            ? $fiscalData['emission_mode']
            : $issuerDefaults['emission_mode'];
        $emissionModeLabel = $emissionModes[$emissionMode] ?? $emissionModes[Setting::EMISSION_MODE_FISCAL_MACHINE];
        $isSpecialTaxpayer = array_key_exists('is_special_taxpayer', $fiscalData)
            ? (bool) $fiscalData['is_special_taxpayer']
            : $issuerDefaults['is_special_taxpayer'];
        $controlRange = isset($fiscalData['control_number_range']) && is_string($fiscalData['control_number_range']) && $fiscalData['control_number_range'] !== ''
            ? $fiscalData['control_number_range']
            : $issuerDefaults['control_number_range'];
        /** @var array<string, mixed> $printerData */
        $printerData = is_array($fiscalData['authorized_printer'] ?? null) ? $fiscalData['authorized_printer'] : [];
        $emittedAt = $invoice->created_at ?? now();
        $emittedDate = isset($fiscalData['emitted_date']) && is_string($fiscalData['emitted_date']) && $fiscalData['emitted_date'] !== ''
            ? $fiscalData['emitted_date']
            : $emittedAt->format('d/m/Y');
        $emittedTime = isset($fiscalData['emitted_time']) && is_string($fiscalData['emitted_time']) && $fiscalData['emitted_time'] !== ''
            ? $fiscalData['emitted_time']
            : $emittedAt->format('H:i:s');
        $isOriginalPrinted = $invoice->print_count > 0;
        $printCopyUrl = route('pos.invoices.print', ['invoice' => $invoice->id, 'format' => 'pdf', 'copy' => 1]);

        return [
            'kind' => 'invoice',
            'document_type' => 'FACTURA',
            'id' => $invoice->id,
            'document_number' => $invoice->invoice_number,
            'control_number' => $controlNumber,
            'emitted_date' => $emittedDate,
            'emitted_time' => $emittedTime,
            'print_count' => $invoice->print_count,
            'is_original_printed' => $isOriginalPrinted,
            'created_at' => $invoice->created_at?->toIso8601String(),
            'created_at_formatted' => $invoice->created_at?->format('d/m/Y H:i') ?? '-',
            'order_code' => $invoice->order->code ?? 'N/A',
            'table_identifier' => $invoice->order->diningTable->identifier ?? 'Barra / Para Llevar',
            'payment_condition' => strtoupper($invoice->payment_condition ?: 'CONTADO'),
            'print_url' => $isOriginalPrinted
                ? $printCopyUrl
                : route('pos.invoices.print', ['invoice' => $invoice->id, 'format' => 'pdf']),
            'print_copy_url' => $printCopyUrl,
            'issuer' => [
                'business_name' => $invoice->issuer_business_name ?: $issuerDefaults['business_name'],
                'rif' => $invoice->issuer_rif ?: $issuerDefaults['rif'],
                'address' => $invoice->issuer_address ?: $issuerDefaults['address'],
                'phone' => $issuerDefaults['phone'],
                'fiscal_machine_serial' => $invoice->fiscal_machine_serial ?: $issuerDefaults['fiscal_machine_serial'],
                'seniat_providence' => isset($fiscalData['seniat_providence']) && is_string($fiscalData['seniat_providence']) && $fiscalData['seniat_providence'] !== ''
                    ? $fiscalData['seniat_providence']
                    : $issuerDefaults['seniat_providence'],
                'emission_mode' => $emissionMode,
                'emission_mode_label' => $emissionModeLabel,
                'is_special_taxpayer' => $isSpecialTaxpayer,
                'control_number_range' => $controlRange,
                'authorized_printer' => [
                    'name' => (string) ($printerData['name'] ?? $issuerDefaults['authorized_printer_name']),
                    'rif' => (string) ($printerData['rif'] ?? $issuerDefaults['authorized_printer_rif']),
                    'providence' => (string) ($printerData['providence'] ?? $issuerDefaults['authorized_printer_providence']),
                    'elaboration_date' => (string) ($printerData['elaboration_date'] ?? $issuerDefaults['authorized_printer_date']),
                ],
            ],
            'customer' => [
                'name' => $customerName,
                'identification' => $customerIdentification,
                'phone' => $customerPhone,
                'address' => $customerAddress,
            ],
            'amounts' => [
                'exempt_amount' => round((float) $invoice->exempt_amount, 2),
                'taxable_base' => round((float) $invoice->taxable_base, 2),
                'subtotal' => round((float) $invoice->subtotal, 2),
                'tax' => round((float) $invoice->tax, 2),
                'discount' => round((float) $invoice->discount, 2),
                'tip' => round((float) $invoice->tip, 2),
                'igtf_amount' => round((float) $invoice->igtf_amount, 2),
                'total' => round((float) $invoice->total, 2),
                'grand_total_with_igtf' => round((float) $invoice->total + (float) $invoice->igtf_amount, 2),
            ],
            'tax_breakdown' => $this->normalizeTaxBreakdown(
                fiscalData: $invoice->fiscal_data,
                subtotal: (float) $invoice->subtotal,
                tax: (float) $invoice->tax,
                total: (float) $invoice->total,
                igtfAmount: (float) $invoice->igtf_amount,
                exchangeRate: $exchangeRate
            ),
            'payment' => [
                'method' => $invoice->payment_method,
                'method_label' => self::paymentMethodLabel($invoice->payment_method),
                'currency' => $invoice->currency ?: 'VES',
                'exchange_rate' => $exchangeRate,
                'operation_id' => $invoice->operation_id ?: 'N/A',
                'bank' => $paymentBank !== '' ? $paymentBank : null,
                'received_amount' => round((float) $invoice->received_amount, 2),
                'change_amount' => round((float) $invoice->change_amount, 2),
                'cash_shift_label' => $cashShiftLabel,
            ],
            'show_split_payments' => $invoice->payment_method === Invoice::METHOD_SPLIT || $splitPayments !== [],
            'split_payments' => $splitPayments,
            'items' => $this->normalizeItems($rawItems ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $fiscalData
     * @return array<string, mixed>
     */
    protected function normalizeTaxBreakdown(
        ?array $fiscalData,
        float $subtotal,
        float $tax,
        float $total,
        float $igtfAmount,
        float $exchangeRate
    ): array {
        /** @var array<string, mixed> $tb */
        $tb = is_array($fiscalData) && is_array($fiscalData['tax_breakdown'] ?? null) ? $fiscalData['tax_breakdown'] : [];
        /** @var array<string, mixed> $rates */
        $rates = is_array($fiscalData) && is_array($fiscalData['exchange_rates'] ?? null) ? $fiscalData['exchange_rates'] : [];

        $usdRate = (float) ($rates['USD'] ?? ($exchangeRate > 0 ? $exchangeRate : 45.5));
        $eurRate = (float) ($rates['EUR'] ?? 49.5);
        $rateDate = isset($rates['rate_date']) && is_string($rates['rate_date']) ? $rates['rate_date'] : '';

        $computedIgtf = $igtfAmount > 0
            ? $igtfAmount
            : (float) ($tb['igtf_amount'] ?? 0.0);
        $grandTotalWithIgtf = round($total + $computedIgtf, 2);

        return [
            'exempt_amount' => round((float) ($tb['exempt_amount'] ?? ($tax <= 0 ? $subtotal : 0)), 2),
            'taxable_base_general' => round((float) ($tb['taxable_base_general'] ?? ($tax > 0 ? max(0, $subtotal - $tax) : 0)), 2),
            'tax_amount_general' => round((float) ($tb['tax_amount_general'] ?? $tax), 2),
            'taxable_base_reduced' => round((float) ($tb['taxable_base_reduced'] ?? 0), 2),
            'tax_amount_reduced' => round((float) ($tb['tax_amount_reduced'] ?? 0), 2),
            'taxable_base_additional' => round((float) ($tb['taxable_base_additional'] ?? 0), 2),
            'tax_amount_additional' => round((float) ($tb['tax_amount_additional'] ?? 0), 2),
            'subtotal_without_tax' => round((float) ($tb['subtotal_without_tax'] ?? max(0, $subtotal - $tax)), 2),
            'total_iva' => round($tax, 2),
            'total' => round($total, 2),
            'igtf_base' => round((float) ($tb['igtf_base'] ?? 0), 2),
            'igtf_amount' => round($computedIgtf, 2),
            'usd_rate' => round($usdRate, 2),
            'eur_rate' => round($eurRate, 2),
            'rate_date' => $rateDate,
            'total_usd' => $usdRate > 0 ? round($total / $usdRate, 2) : 0.0,
            'total_eur' => $eurRate > 0 ? round($total / $eurRate, 2) : 0.0,
            'total_with_igtf_usd' => $usdRate > 0 ? round($grandTotalWithIgtf / $usdRate, 2) : 0.0,
            'total_with_igtf_eur' => $eurRate > 0 ? round($grandTotalWithIgtf / $eurRate, 2) : 0.0,
        ];
    }

    /**
     * @param  Collection<int, OrderItem>  $orderItems
     * @return list<array<string, mixed>>
     */
    protected function mapOrderItems(Collection $orderItems): array
    {
        $items = [];
        foreach ($orderItems as $item) {
            $rate = (float) ($item->tax_rate ?? 16.0);
            $extracted = $this->taxService->extractIncludedTax((float) $item->subtotal, $rate);

            $items[] = [
                'sku' => $item->product !== null ? $item->product->sku : 'ITEM',
                'quantity' => $item->quantity,
                'name' => $item->product !== null ? $item->product->name : 'Producto',
                'unit_price' => (float) $item->unit_price,
                'tax_rate' => $rate,
                'tax_code' => Invoice::resolveTaxCode($rate),
                'tax' => $item->tax ?? $extracted['tax'],
                'subtotal' => (float) $item->subtotal,
            ];
        }

        return $items;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    protected function normalizeItems(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            $rate = (float) ($item['tax_rate'] ?? 16.0);
            $subVal = (float) ($item['subtotal'] ?? 0);
            $extracted = $this->taxService->extractIncludedTax($subVal, $rate);
            $taxVal = isset($item['tax']) ? (float) $item['tax'] : $extracted['tax'];

            $normalized[] = [
                'quantity' => (float) ($item['quantity'] ?? 1),
                'sku' => (string) ($item['sku'] ?? 'ITEM'),
                'name' => (string) ($item['name'] ?? 'Producto'),
                'unit_price' => round((float) ($item['unit_price'] ?? 0), 2),
                'tax_rate' => $rate,
                'tax_code' => (string) ($item['tax_code'] ?? Invoice::resolveTaxCode($rate)),
                'tax' => round($taxVal, 2),
                'subtotal' => round($subVal, 2),
            ];
        }

        return $normalized;
    }
}
