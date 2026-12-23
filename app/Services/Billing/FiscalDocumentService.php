<?php

namespace App\Services\Billing;

use App\Models\Customer;
use App\Models\FiscalSequence;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\Currency\ExchangeRateService;
use Illuminate\Support\Facades\DB;

class FiscalDocumentService
{
    public function __construct(
        protected ExchangeRateService $currencyService,
        protected TaxCalculationService $taxService
    ) {}

    /**
     * Atomically generate the next consecutive SENIAT fiscal control number using a row lock.
     */
    public function nextControlNumber(string $series = '00'): string
    {
        return DB::transaction(function () use ($series): string {
            $sequence = FiscalSequence::query()
                ->where('series', $series)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $existingMax = (int) Invoice::query()->count();
                $sequence = FiscalSequence::create([
                    'series' => $series,
                    'last_number' => $existingMax,
                ]);
            }

            $nextNumber = $sequence->last_number + 1;
            $sequence->update(['last_number' => $nextNumber]);

            return $series.'-'.str_pad((string) $nextNumber, 8, '0', STR_PAD_LEFT);
        });
    }

    /**
     * Atomically generate the next consecutive, unique SENIAT invoice number (Art. 13 Num. 2 / Art. 14 Num. 3).
     */
    public function nextInvoiceNumber(string $series = 'FAC'): string
    {
        return DB::transaction(function () use ($series): string {
            $sequence = FiscalSequence::query()
                ->where('series', $series)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $existingCount = (int) Invoice::query()->count();
                $sequence = FiscalSequence::create([
                    'series' => $series,
                    'last_number' => $existingCount,
                ]);
            }

            $nextNumber = $sequence->last_number + 1;
            $sequence->update(['last_number' => $nextNumber]);

            return str_pad((string) $nextNumber, 8, '0', STR_PAD_LEFT);
        });
    }

    /**
     * Build a normalized SENIAT items tax summary array from an Order's items.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildItemsSummary(Order $order): array
    {
        $order->loadMissing('items.product');

        return $order->items->map(function ($item): array {
            $product = $item->product;
            $rate = (float) ($item->tax_rate ?? ($product ? $product->tax_rate : null) ?? 16.0);
            $subtotal = (float) $item->subtotal;
            $extracted = $this->taxService->extractIncludedTax($subtotal, $rate);
            $itemTax = $item->tax !== null ? (float) $item->tax : $extracted['tax'];

            return [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'sku' => $product->sku ?? 'ITEM',
                'name' => $product->name ?? 'Producto',
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'subtotal' => $subtotal,
                'tax_rate' => $rate,
                'tax_code' => $this->taxService->resolveTaxCode($rate),
                'tax' => $itemTax,
                'modifiers' => $item->modifiers,
            ];
        })->values()->all();
    }

    /**
     * Enrich an Invoice before persistence with SENIAT issuer/customer fields, control number,
     * LIVA/IGTF tax breakdown, and accurate BCV USD & EUR exchange rates.
     */
    public function enrichInvoice(Invoice $invoice): void
    {
        $issuer = Setting::getFiscalIssuerData();

        if (empty($invoice->invoice_number)) {
            $invoice->invoice_number = $this->nextInvoiceNumber();
        }

        if (empty($invoice->control_number)) {
            $invoice->control_number = $this->nextControlNumber();
        }

        if (empty($invoice->fiscal_machine_serial)) {
            $invoice->fiscal_machine_serial = $issuer['fiscal_machine_serial'];
        }

        if (empty($invoice->issuer_business_name)) {
            $invoice->issuer_business_name = $issuer['business_name'];
        }

        if (empty($invoice->issuer_rif)) {
            $invoice->issuer_rif = $issuer['rif'];
        }

        if (empty($invoice->issuer_address)) {
            $invoice->issuer_address = $issuer['address'];
        }

        if (empty($invoice->payment_condition)) {
            $invoice->payment_condition = Invoice::CONDITION_CASH;
        }

        $order = $invoice->order_id ? Order::with(['customer', 'items.product'])->find($invoice->order_id) : null;
        $customer = $invoice->customer_id ? Customer::find($invoice->customer_id) : ($order ? $order->customer : null);

        if (empty($invoice->customer_name)) {
            $invoice->customer_name = $customer !== null ? $customer->name : 'Consumidor Final';
        }

        if (empty($invoice->customer_identification)) {
            $invoice->customer_identification = ($customer !== null && ! empty($customer->identification_number))
                ? $customer->identification_number
                : 'V-00000000';
        }

        if (empty($invoice->customer_address)) {
            $invoice->customer_address = ($customer !== null && ! empty($customer->address))
                ? $customer->address
                : 'Caracas, Distrito Capital';
        }

        if (empty($invoice->customer_phone)) {
            $invoice->customer_phone = ($customer !== null && ! empty($customer->phone))
                ? $customer->phone
                : 'N/A';
        }

        $fiscalData = is_array($invoice->fiscal_data) ? $invoice->fiscal_data : [];
        $rawItems = $fiscalData['items_tax_summary'] ?? [];
        $itemsSummary = is_array($rawItems) ? $rawItems : [];

        if (empty($itemsSummary) && $order && $order->items->isNotEmpty()) {
            $itemsSummary = $this->buildItemsSummary($order);
        } else {
            $itemsSummary = $this->normalizeItemsSummary($itemsSummary);
        }

        $payments = is_array($invoice->payment_breakdown) ? ($invoice->payment_breakdown['payments'] ?? null) : null;
        $breakdown = $this->taxService->computeTaxBreakdown(
            items: $itemsSummary,
            subtotal: (float) ($invoice->subtotal ?? 0),
            tax: (float) ($invoice->tax ?? 0),
            discount: (float) ($invoice->discount ?? 0),
            tip: (float) ($invoice->tip ?? 0),
            total: (float) ($invoice->total ?? 0),
            paymentMethod: (string) ($invoice->payment_method ?: Invoice::METHOD_CASH),
            payments: is_array($payments) ? $payments : null,
            applyIgtf: $issuer['is_special_taxpayer']
        );

        $rawAttributes = $invoice->getAttributes();

        if (! isset($rawAttributes['exempt_amount']) || (int) $rawAttributes['exempt_amount'] === 0) {
            $invoice->exempt_amount = $breakdown['exempt_amount'];
        }

        if (! isset($rawAttributes['taxable_base']) || (int) $rawAttributes['taxable_base'] === 0) {
            $invoice->taxable_base = $breakdown['taxable_base_total'];
        }

        if (! isset($rawAttributes['igtf_amount']) || (int) $rawAttributes['igtf_amount'] === 0) {
            $invoice->igtf_amount = $breakdown['igtf_amount'];
        }

        $rates = $this->currencyService->getAllCurrentRates();
        $currency = strtoupper((string) ($invoice->currency ?: 'VES'));
        $usdRate = ($currency === 'USD' && ! empty($invoice->exchange_rate))
            ? (float) $invoice->exchange_rate
            : (float) ($rates['USD'] ?? 45.5);
        $eurRate = ($currency === 'EUR' && ! empty($invoice->exchange_rate))
            ? (float) $invoice->exchange_rate
            : (float) ($rates['EUR'] ?? 49.5);
        $totalVes = (float) ($invoice->total ?? 0);

        if (empty($invoice->exchange_rate)) {
            $invoice->exchange_rate = $currency === 'EUR' ? $eurRate : $usdRate;
        }

        $rateDate = $this->currencyService->getLatestRateDate();
        $totalWithIgtf = round($totalVes + (float) $breakdown['igtf_amount'], 2);
        $emittedAt = $invoice->created_at ?? now();

        $invoice->fiscal_data = array_merge($fiscalData, [
            'document_type' => 'FACTURA',
            'seniat_providence' => $issuer['seniat_providence'],
            'emission_mode' => $issuer['emission_mode'],
            'is_special_taxpayer' => $issuer['is_special_taxpayer'],
            'control_number' => $invoice->control_number,
            'control_number_range' => $issuer['control_number_range'],
            'fiscal_machine_serial' => $invoice->fiscal_machine_serial,
            'payment_condition' => $invoice->payment_condition,
            'emitted_date' => $emittedAt->format('d/m/Y'),
            'emitted_time' => $emittedAt->format('H:i:s'),
            'authorized_printer' => [
                'name' => $issuer['authorized_printer_name'],
                'rif' => $issuer['authorized_printer_rif'],
                'providence' => $issuer['authorized_printer_providence'],
                'elaboration_date' => $issuer['authorized_printer_date'],
            ],
            'issuer' => [
                'business_name' => $invoice->issuer_business_name,
                'rif' => $invoice->issuer_rif,
                'address' => $invoice->issuer_address,
                'phone' => $issuer['phone'],
            ],
            'customer' => [
                'name' => $invoice->customer_name,
                'identification' => $invoice->customer_identification,
                'address' => $invoice->customer_address,
                'phone' => $invoice->customer_phone,
            ],
            'customer_name' => $invoice->customer_name,
            'customer_identification' => $invoice->customer_identification,
            'customer_address' => $invoice->customer_address,
            'customer_phone' => $invoice->customer_phone,
            'tax_breakdown' => $breakdown,
            'exchange_rates' => [
                'USD' => $usdRate,
                'EUR' => $eurRate,
                'rate_date' => $rateDate,
                'total_usd' => $usdRate > 0 ? round($totalVes / $usdRate, 2) : 0.0,
                'total_eur' => $eurRate > 0 ? round($totalVes / $eurRate, 2) : 0.0,
                'total_with_igtf_usd' => $usdRate > 0 ? round($totalWithIgtf / $usdRate, 2) : 0.0,
                'total_with_igtf_eur' => $eurRate > 0 ? round($totalWithIgtf / $eurRate, 2) : 0.0,
            ],
            'items_tax_summary' => $itemsSummary,
        ]);
    }

    /**
     * Build an ephemeral, strictly non-printable consumption review summary for on-screen verification.
     * Complies with Art. 49 Prov. SNAT/2011/00071 and Art. 47 Prov. SNAT/2026/00093 (no printable prebill with amounts).
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function buildScreenPrebillSummary(Order $order, ?User $user = null, array $overrides = []): array
    {
        $order->loadMissing(['diningTable', 'customer', 'items.product']);

        $issuer = Setting::getFiscalIssuerData();
        $customer = $order->customer;

        $pick = function (string $key, ?string $customerValue, string $fallback) use ($overrides): string {
            $override = isset($overrides[$key]) && is_string($overrides[$key]) ? trim($overrides[$key]) : '';
            if ($override !== '') {
                return $override;
            }

            if ($customerValue !== null && trim($customerValue) !== '') {
                return trim($customerValue);
            }

            return $fallback;
        };

        $customerName = $pick('customer_name', $customer?->name, 'Consumidor Final');
        $customerIdentification = $pick('customer_identification', $customer?->identification_number, 'V-00000000');
        $customerAddress = $pick('customer_address', $customer?->address, 'Caracas, Distrito Capital');
        $customerPhone = $pick('customer_phone', $customer?->phone, 'N/A');

        $items = $this->buildItemsSummary($order);
        $subtotal = (float) ($order->subtotal ?? 0);
        $discount = (float) ($order->discount ?? 0);
        $tax = (float) ($order->tax ?? 0);
        $tip = (float) ($order->tip ?? 0);
        $total = (float) ($order->total ?? 0);
        $itemsCount = (int) $order->items->sum('quantity');

        $breakdown = $this->taxService->computeTaxBreakdown(
            items: $items,
            subtotal: $subtotal,
            tax: $tax,
            discount: $discount,
            tip: $tip,
            total: $total,
            paymentMethod: Invoice::METHOD_CASH,
            applyIgtf: $issuer['is_special_taxpayer']
        );

        $igtfRef = $issuer['is_special_taxpayer']
            ? round($total * (TaxCalculationService::IGTF_RATE / 100), 2)
            : 0.0;
        $breakdown['igtf_referential_base'] = $issuer['is_special_taxpayer'] ? $total : 0.0;
        $breakdown['igtf_referential_amount'] = $igtfRef;

        $rates = $this->currencyService->getAllCurrentRates();
        $usdRate = (float) ($rates['USD'] ?? 45.5);
        $eurRate = (float) ($rates['EUR'] ?? 49.5);

        return [
            'document_type' => 'REVISION DE CONSUMO EN PANTALLA - NO IMPRIMIBLE',
            'is_non_fiscal' => true,
            'printable' => false,
            'compliance_reference' => 'Art. 49 Providencia Administrativa SENIAT N° SNAT/2011/00071 / Art. 47 Providencia N° SNAT/2026/00093',
            'legal_notice' => 'Consulta interna solo en pantalla. Prohibida su impresión o entrega al cliente como documento de cobro (Art. 49 SNAT/2011/00071 y Art. 47 SNAT/2026/00093). El único comprobante válido con montos es la Factura Fiscal.',
            'order_id' => $order->id,
            'order_code' => $order->code,
            'table_identifier' => $order->diningTable !== null ? $order->diningTable->identifier : 'Barra / Llevar',
            'emitted_by' => $user !== null ? $user->name : 'Caja',
            'generated_at' => now()->format('d/m/Y H:i:s'),
            'issuer' => [
                'business_name' => $issuer['business_name'],
                'rif' => $issuer['rif'],
                'address' => $issuer['address'],
                'phone' => $issuer['phone'],
                'seniat_providence' => $issuer['seniat_providence'],
            ],
            'customer' => [
                'name' => $customerName,
                'identification' => $customerIdentification,
                'address' => $customerAddress,
                'phone' => $customerPhone,
            ],
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'tip' => $tip,
            'exempt_amount' => (float) $breakdown['exempt_amount'],
            'taxable_base' => (float) $breakdown['taxable_base_total'],
            'igtf_amount' => $igtfRef,
            'total' => $total,
            'items_count' => $itemsCount,
            'items' => $items,
            'tax_breakdown' => $breakdown,
            'exchange_rates' => [
                'USD' => $usdRate,
                'EUR' => $eurRate,
                'total_usd' => $usdRate > 0 ? round($total / $usdRate, 2) : 0.0,
                'total_eur' => $eurRate > 0 ? round($total / $eurRate, 2) : 0.0,
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeItemsSummary(array $items): array
    {
        return array_values(array_map(function (array $item): array {
            $rate = (float) ($item['tax_rate'] ?? 16.0);
            $item['tax_code'] = $item['tax_code'] ?? $this->taxService->resolveTaxCode($rate);
            $item['sku'] = $item['sku'] ?? 'ITEM';

            return $item;
        }, $items));
    }
}
