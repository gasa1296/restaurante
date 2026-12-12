<?php

namespace App\Services\Billing;

use App\Models\Customer;
use App\Models\FiscalSequence;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Prebill;
use App\Models\Setting;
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
            payments: is_array($payments) ? $payments : null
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

        $invoice->fiscal_data = array_merge($fiscalData, [
            'document_type' => 'FACTURA',
            'seniat_providence' => $issuer['seniat_providence'],
            'control_number' => $invoice->control_number,
            'fiscal_machine_serial' => $invoice->fiscal_machine_serial,
            'payment_condition' => $invoice->payment_condition,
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
                'total_usd' => $usdRate > 0 ? round($totalVes / $usdRate, 2) : 0.0,
                'total_eur' => $eurRate > 0 ? round($totalVes / $eurRate, 2) : 0.0,
            ],
            'items_tax_summary' => $itemsSummary,
        ]);
    }

    /**
     * Enrich a Prebill before persistence mirroring the SENIAT fiscal layout (non-fiscal document).
     */
    public function enrichPrebill(Prebill $prebill): void
    {
        $issuer = Setting::getFiscalIssuerData();

        if (empty($prebill->issuer_business_name)) {
            $prebill->issuer_business_name = $issuer['business_name'];
        }

        if (empty($prebill->issuer_rif)) {
            $prebill->issuer_rif = $issuer['rif'];
        }

        if (empty($prebill->issuer_address)) {
            $prebill->issuer_address = $issuer['address'];
        }

        $order = $prebill->order_id ? Order::with(['customer', 'items.product'])->find($prebill->order_id) : null;
        $customer = $prebill->customer_id ? Customer::find($prebill->customer_id) : ($order ? $order->customer : null);

        if (empty($prebill->customer_id) && $customer) {
            $prebill->customer_id = $customer->id;
        }

        if (empty($prebill->customer_name)) {
            $prebill->customer_name = $customer !== null ? $customer->name : 'Consumidor Final';
        }

        if (empty($prebill->customer_identification)) {
            $prebill->customer_identification = ($customer !== null && ! empty($customer->identification_number))
                ? $customer->identification_number
                : 'V-00000000';
        }

        if (empty($prebill->customer_address)) {
            $prebill->customer_address = ($customer !== null && ! empty($customer->address))
                ? $customer->address
                : 'Caracas, Distrito Capital';
        }

        if (empty($prebill->customer_phone)) {
            $prebill->customer_phone = ($customer !== null && ! empty($customer->phone))
                ? $customer->phone
                : 'N/A';
        }

        $snapshot = is_array($prebill->snapshot) ? $prebill->snapshot : [];

        if (empty($snapshot) && $order && $order->items->isNotEmpty()) {
            $snapshot = $this->buildItemsSummary($order);
        } else {
            $snapshot = $this->normalizeItemsSummary($snapshot);
        }

        $prebill->snapshot = $snapshot;

        $rawAttributes = $prebill->getAttributes();

        if (! isset($rawAttributes['discount']) && $order) {
            $prebill->discount = (float) ($order->discount ?? 0);
        }

        if (! isset($rawAttributes['tip']) && $order) {
            $prebill->tip = (float) ($order->tip ?? 0);
        }

        $breakdown = $this->taxService->computeTaxBreakdown(
            items: $snapshot,
            subtotal: (float) ($prebill->subtotal ?? 0),
            tax: (float) ($prebill->tax ?? 0),
            discount: (float) ($prebill->discount ?? 0),
            tip: (float) ($prebill->tip ?? 0),
            total: (float) ($prebill->total ?? 0),
            paymentMethod: Invoice::METHOD_CASH
        );

        $totalVes = (float) ($prebill->total ?? 0);
        $breakdown['igtf_referential_base'] = $totalVes;
        $breakdown['igtf_referential_amount'] = round($totalVes * (TaxCalculationService::IGTF_RATE / 100), 2);

        if (! isset($rawAttributes['exempt_amount']) || (int) $rawAttributes['exempt_amount'] === 0) {
            $prebill->exempt_amount = $breakdown['exempt_amount'];
        }

        if (! isset($rawAttributes['taxable_base']) || (int) $rawAttributes['taxable_base'] === 0) {
            $prebill->taxable_base = $breakdown['taxable_base_total'];
        }

        if (! isset($rawAttributes['igtf_amount']) || (int) $rawAttributes['igtf_amount'] === 0) {
            $prebill->igtf_amount = $breakdown['igtf_referential_amount'];
        }

        $rates = $this->currencyService->getAllCurrentRates();
        $usdRate = (float) ($prebill->exchange_rate ?: ($rates['USD'] ?? 45.5));
        $eurRate = (float) ($rates['EUR'] ?? 49.5);

        if (empty($prebill->exchange_rate)) {
            $prebill->exchange_rate = $usdRate;
        }

        $fiscalData = is_array($prebill->fiscal_data) ? $prebill->fiscal_data : [];

        $prebill->fiscal_data = array_merge($fiscalData, [
            'document_type' => 'PRECUENTA - DOCUMENTO NO FISCAL',
            'is_non_fiscal' => true,
            'seniat_providence' => $issuer['seniat_providence'],
            'issuer' => [
                'business_name' => $prebill->issuer_business_name,
                'rif' => $prebill->issuer_rif,
                'address' => $prebill->issuer_address,
                'phone' => $issuer['phone'],
            ],
            'customer' => [
                'name' => $prebill->customer_name,
                'identification' => $prebill->customer_identification,
                'address' => $prebill->customer_address,
                'phone' => $prebill->customer_phone,
            ],
            'customer_name' => $prebill->customer_name,
            'customer_identification' => $prebill->customer_identification,
            'customer_address' => $prebill->customer_address,
            'customer_phone' => $prebill->customer_phone,
            'tax_breakdown' => $breakdown,
            'exchange_rates' => [
                'USD' => $usdRate,
                'EUR' => $eurRate,
                'total_usd' => $usdRate > 0 ? round($totalVes / $usdRate, 2) : 0.0,
                'total_eur' => $eurRate > 0 ? round($totalVes / $eurRate, 2) : 0.0,
            ],
            'items_tax_summary' => $snapshot,
        ]);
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
