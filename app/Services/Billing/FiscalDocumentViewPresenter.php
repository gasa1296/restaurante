<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\OrderItem;
use App\Models\Prebill;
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

        /** @var array<int, array<string, mixed>> $splitRaw */
        $splitRaw = is_array($invoice->payment_breakdown) ? ($invoice->payment_breakdown['payments'] ?? []) : [];
        $splitPayments = array_map(function (array $p): array {
            $method = (string) ($p['method'] ?? '');

            return [
                'method' => $method,
                'method_label' => self::paymentMethodLabel($method),
                'amount' => round((float) ($p['amount'] ?? 0), 2),
                'reference' => (string) ($p['reference'] ?? ($p['operation_id'] ?? '-')),
                'change' => round((float) ($p['change'] ?? 0), 2),
            ];
        }, $splitRaw);

        return [
            'kind' => 'invoice',
            'id' => $invoice->id,
            'document_number' => $invoice->invoice_number,
            'control_number' => $controlNumber,
            'created_at' => $invoice->created_at?->toIso8601String(),
            'created_at_formatted' => $invoice->created_at?->format('d/m/Y H:i') ?? '-',
            'order_code' => $invoice->order->code ?? 'N/A',
            'table_identifier' => $invoice->order->diningTable->identifier ?? 'Barra / Para Llevar',
            'payment_condition' => strtoupper($invoice->payment_condition ?: 'CONTADO'),
            'print_url' => route('pos.invoices.print', ['invoice' => $invoice->id, 'format' => 'pdf']),
            'issuer' => [
                'business_name' => $invoice->issuer_business_name ?: $issuerDefaults['business_name'],
                'rif' => $invoice->issuer_rif ?: $issuerDefaults['rif'],
                'address' => $invoice->issuer_address ?: $issuerDefaults['address'],
                'fiscal_machine_serial' => $invoice->fiscal_machine_serial ?: $issuerDefaults['fiscal_machine_serial'],
                'seniat_providence' => $issuerDefaults['seniat_providence'],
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
            ],
            'tax_breakdown' => $this->normalizeTaxBreakdown(
                fiscalData: $invoice->fiscal_data,
                subtotal: (float) $invoice->subtotal,
                tax: (float) $invoice->tax,
                total: (float) $invoice->total,
                igtfAmount: (float) $invoice->igtf_amount,
                exchangeRate: $exchangeRate,
                isPrebill: false
            ),
            'payment' => [
                'method' => $invoice->payment_method,
                'method_label' => self::paymentMethodLabel($invoice->payment_method),
                'currency' => $invoice->currency ?: 'VES',
                'exchange_rate' => $exchangeRate,
                'operation_id' => $invoice->operation_id ?: 'N/A',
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
     * Present a Prebill model with homologated non-fiscal SENIAT structure.
     *
     * @return array<string, mixed>
     */
    public function presentPrebill(Prebill $prebill): array
    {
        $prebill->loadMissing(['order.diningTable', 'order.customer', 'order.items.product', 'customer', 'user']);
        $issuerDefaults = Setting::getFiscalIssuerData();
        $exchangeRate = (float) ($prebill->exchange_rate ?? 45.5);

        $customerName = $prebill->customer_name
            ?: ($prebill->customer?->name
                ?: ($prebill->order?->customer?->name ?: 'Consumidor Final'));
        $customerIdentification = $prebill->customer_identification
            ?: ($prebill->customer?->identification_number
                ?: ($prebill->order?->customer?->identification_number ?: 'V-00000000'));
        $customerPhone = $prebill->customer_phone
            ?: ($prebill->customer?->phone
                ?: ($prebill->order?->customer?->phone ?: 'N/A'));
        $customerAddress = $prebill->customer_address
            ?: ($prebill->customer?->address
                ?: ($prebill->order?->customer?->address ?: 'Caracas, Distrito Capital'));

        /** @var array<int, array<string, mixed>>|null $rawItems */
        $rawItems = $prebill->snapshot ?? ($prebill->fiscal_data['items_tax_summary'] ?? null);
        if (empty($rawItems) && $prebill->order !== null) {
            $rawItems = $this->mapOrderItems($prebill->order->items);
        }

        return [
            'kind' => 'prebill',
            'id' => $prebill->id,
            'document_number' => $prebill->code,
            'control_number' => null,
            'created_at' => $prebill->created_at?->toIso8601String(),
            'created_at_formatted' => $prebill->created_at?->format('d/m/Y H:i') ?? '-',
            'order_code' => $prebill->order->code ?? 'N/A',
            'table_identifier' => $prebill->order->diningTable->identifier ?? 'Barra / Para Llevar',
            'emitted_by' => $prebill->user->name ?? 'Caja',
            'items_count' => $prebill->items_count,
            'print_url' => route('pos.prebills.print', ['prebill' => $prebill->id, 'format' => 'pdf']),
            'issuer' => [
                'business_name' => $prebill->issuer_business_name ?: $issuerDefaults['business_name'],
                'rif' => $prebill->issuer_rif ?: $issuerDefaults['rif'],
                'address' => $prebill->issuer_address ?: $issuerDefaults['address'],
                'fiscal_machine_serial' => $issuerDefaults['fiscal_machine_serial'],
                'seniat_providence' => $issuerDefaults['seniat_providence'],
            ],
            'customer' => [
                'name' => $customerName,
                'identification' => $customerIdentification,
                'phone' => $customerPhone,
                'address' => $customerAddress,
            ],
            'amounts' => [
                'exempt_amount' => round((float) $prebill->exempt_amount, 2),
                'taxable_base' => round((float) $prebill->taxable_base, 2),
                'subtotal' => round((float) $prebill->subtotal, 2),
                'tax' => round((float) $prebill->tax, 2),
                'discount' => round((float) $prebill->discount, 2),
                'tip' => round((float) $prebill->tip, 2),
                'igtf_amount' => round((float) $prebill->igtf_amount, 2),
                'total' => round((float) $prebill->total, 2),
            ],
            'tax_breakdown' => $this->normalizeTaxBreakdown(
                fiscalData: $prebill->fiscal_data,
                subtotal: (float) $prebill->subtotal,
                tax: (float) $prebill->tax,
                total: (float) $prebill->total,
                igtfAmount: (float) $prebill->igtf_amount,
                exchangeRate: $exchangeRate,
                isPrebill: true
            ),
            'payment' => null,
            'show_split_payments' => false,
            'split_payments' => [],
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
        float $exchangeRate,
        bool $isPrebill
    ): array {
        /** @var array<string, mixed> $tb */
        $tb = is_array($fiscalData) && is_array($fiscalData['tax_breakdown'] ?? null) ? $fiscalData['tax_breakdown'] : [];
        /** @var array<string, mixed> $rates */
        $rates = is_array($fiscalData) && is_array($fiscalData['exchange_rates'] ?? null) ? $fiscalData['exchange_rates'] : [];

        $usdRate = (float) ($rates['USD'] ?? ($exchangeRate > 0 ? $exchangeRate : 45.5));
        $eurRate = (float) ($rates['EUR'] ?? 49.5);

        $computedIgtf = $igtfAmount > 0
            ? $igtfAmount
            : (float) ($tb['igtf_amount'] ?? ($isPrebill ? round($total * 0.03, 2) : 0.0));

        return [
            'exempt_amount' => round((float) ($tb['exempt_amount'] ?? ($tax <= 0 ? $subtotal : 0)), 2),
            'taxable_base_general' => round((float) ($tb['taxable_base_general'] ?? ($tax > 0 ? max(0, $subtotal - $tax) : 0)), 2),
            'tax_amount_general' => round((float) ($tb['tax_amount_general'] ?? $tax), 2),
            'taxable_base_reduced' => round((float) ($tb['taxable_base_reduced'] ?? 0), 2),
            'tax_amount_reduced' => round((float) ($tb['tax_amount_reduced'] ?? 0), 2),
            'subtotal_without_tax' => round((float) ($tb['subtotal_without_tax'] ?? max(0, $subtotal - $tax)), 2),
            'total_iva' => round($tax, 2),
            'total' => round($total, 2),
            'igtf_base' => round((float) ($tb['igtf_base'] ?? ($isPrebill ? $total : 0)), 2),
            'igtf_amount' => round($computedIgtf, 2),
            'usd_rate' => round($usdRate, 2),
            'eur_rate' => round($eurRate, 2),
            'total_usd' => $usdRate > 0 ? round($total / $usdRate, 2) : 0.0,
            'total_eur' => $eurRate > 0 ? round($total / $eurRate, 2) : 0.0,
            'is_prebill' => $isPrebill,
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
