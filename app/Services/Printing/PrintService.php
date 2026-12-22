<?php

namespace App\Services\Printing;

use App\Contracts\Printing\PrintDriverInterface;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Setting;
use App\Services\Billing\PaymentGatewayRegistry;
use App\Services\Billing\TaxCalculationService;
use App\Services\Currency\ExchangeRateService;
use Illuminate\Http\Response;

class PrintService
{
    public function __construct(
        protected ExchangeRateService $currencyService,
        protected TaxCalculationService $taxService,
        protected PrintDriverInterface $driver,
        protected PaymentGatewayRegistry $gatewayRegistry
    ) {}

    /**
     * Get print metadata for an ephemeral Prebill generated on-the-fly from an Order.
     *
     * @param  array<string, mixed>  $customerOverrides
     * @return array{type: string, id: int, code: string, method: string, url: string}
     */
    public function getPrebillPrintData(Order $order, string $code, array $customerOverrides = []): array
    {
        $method = Setting::getInvoicePrintMethod();

        $params = [
            'order' => $order->id,
            'format' => $method,
            'code' => $code,
        ];

        foreach (['customer_name', 'customer_identification', 'customer_address', 'customer_phone'] as $key) {
            if (isset($customerOverrides[$key]) && is_string($customerOverrides[$key]) && trim($customerOverrides[$key]) !== '') {
                $params[$key] = trim($customerOverrides[$key]);
            }
        }

        return [
            'type' => 'prebill',
            'id' => $order->id,
            'code' => $code,
            'method' => $method,
            'url' => route('pos.orders.prebill.print', $params),
        ];
    }

    /**
     * Get print metadata for a newly generated Invoice according to configured print method.
     *
     * @return array{type: string, id: int, code: string, method: string, url: string}
     */
    public function getInvoicePrintData(Invoice $invoice): array
    {
        $method = Setting::getInvoicePrintMethod();

        return [
            'type' => 'invoice',
            'id' => $invoice->id,
            'code' => $invoice->invoice_number,
            'method' => $method,
            'url' => route('pos.invoices.print', ['invoice' => $invoice->id, 'format' => $method]),
        ];
    }

    /**
     * Render an ephemeral Prebill document according to the configured print driver,
     * following the same Venezuelan structure as the fiscal invoice.
     *
     * @param  array<string, mixed>  $prebill
     */
    public function renderPrebill(array $prebill): Response
    {
        $issuerDefaults = Setting::getFiscalIssuerData();
        /** @var array<string, mixed> $issuer */
        $issuer = is_array($prebill['issuer'] ?? null) ? $prebill['issuer'] : [];
        /** @var array<string, mixed> $customer */
        $customer = is_array($prebill['customer'] ?? null) ? $prebill['customer'] : [];
        /** @var array<string, mixed> $exchangeRates */
        $exchangeRates = is_array($prebill['exchange_rates'] ?? null) ? $prebill['exchange_rates'] : [];
        $rates = $this->resolveDocumentRates(['exchange_rates' => $exchangeRates], null, 'VES');

        $code = (string) ($prebill['code'] ?? 'PRE-TEMP');
        $orderCode = (string) ($prebill['order_code'] ?? 'N/A');
        $tableIdentifier = (string) ($prebill['table_identifier'] ?? 'Barra / Llevar');
        $emittedBy = (string) ($prebill['emitted_by'] ?? 'Caja');
        $generatedAt = (string) ($prebill['generated_at'] ?? now()->format('d/m/Y H:i:s'));

        $lines = $this->buildIssuerHeaderLines(
            topBanner: '              DOCUMENTO NO FISCAL               ',
            docTitle: '            PRECUENTA - NO FISCAL               ',
            businessName: (string) ($issuer['business_name'] ?? $issuerDefaults['business_name']),
            issuerRif: (string) ($issuer['rif'] ?? $issuerDefaults['rif']),
            issuerAddress: (string) ($issuer['address'] ?? $issuerDefaults['address']),
            issuerPhone: (string) ($issuer['phone'] ?? $issuerDefaults['phone']),
        );

        $lines[] = 'Precuenta Nro    : '.$code;
        $lines[] = 'Comanda Nro      : '.$orderCode;
        $lines[] = 'Mesa / Ubicacion : '.$tableIdentifier;
        $lines[] = 'Atendido por     : '.$emittedBy;
        $lines[] = 'Fecha / Hora     : '.$generatedAt;

        $lines = array_merge($lines, $this->buildCustomerBlockLines(
            header: 'DATOS DEL CLIENTE / ADQUIRIENTE:',
            name: (string) ($customer['name'] ?? 'Consumidor Final'),
            identification: (string) ($customer['identification'] ?? 'V-00000000'),
            address: (string) ($customer['address'] ?? 'Caracas, Distrito Capital'),
            phone: (string) ($customer['phone'] ?? 'N/A'),
        ));

        /** @var array<int, array<string, mixed>> $items */
        $items = is_array($prebill['items'] ?? null) ? $prebill['items'] : [];
        $lines = array_merge($lines, $this->buildItemsLines($items));

        $subtotal = (float) ($prebill['subtotal'] ?? 0);
        $discount = (float) ($prebill['discount'] ?? 0);
        $tax = (float) ($prebill['tax'] ?? 0);
        $tip = (float) ($prebill['tip'] ?? 0);
        $totalVes = (float) ($prebill['total'] ?? 0);

        /** @var array<string, mixed> $breakdown */
        $breakdown = is_array($prebill['tax_breakdown'] ?? null)
            ? $prebill['tax_breakdown']
            : $this->taxService->computeTaxBreakdown(
                items: $items,
                subtotal: $subtotal,
                tax: $tax,
                discount: $discount,
                tip: $tip,
                total: $totalVes
            );

        $igtfRef = (float) ($prebill['igtf_amount'] ?? round($totalVes * (TaxCalculationService::IGTF_RATE / 100), 2));

        $lines = array_merge($lines, $this->buildTaxTotalsLines(
            breakdown: $breakdown,
            subtotal: $subtotal,
            discount: $discount,
            tip: $tip,
            tax: $tax,
            totalVes: $totalVes,
        ));

        $lines[] = sprintf('IGTF (3%% si paga en Divisas)  : %15s', number_format($igtfRef, 2));
        $lines = array_merge($lines, $this->buildExchangeRatesLines($totalVes, $rates['USD'], $rates['EUR']));
        $lines[] = '================================================';
        $lines[] = '   ESTE DOCUMENTO NO TIENE VALIDEZ FISCAL       ';
        $lines[] = '  SIN DERECHO A CREDITO FISCAL - EXIJA FACTURA  ';

        return $this->driver->render("Precuenta {$code}", "Precuenta-{$code}.pdf", $lines);
    }

    /**
     * Render a Venezuelan SENIAT compliant Invoice document according to the configured print driver.
     */
    public function renderInvoice(Invoice $invoice): Response
    {
        $invoice->loadMissing(['order.diningTable', 'order.items.product', 'customer']);
        $issuer = Setting::getFiscalIssuerData();
        $rates = $this->resolveDocumentRates($invoice->fiscal_data, $invoice->exchange_rate, (string) ($invoice->currency ?: 'VES'));

        $order = $invoice->order;
        $customer = $invoice->customer;
        $controlNumber = $invoice->control_number ?: ('00-'.str_pad((string) $invoice->id, 8, '0', STR_PAD_LEFT));
        $machineSerial = $invoice->fiscal_machine_serial ?: $issuer['fiscal_machine_serial'];
        $providence = (string) (is_array($invoice->fiscal_data) && isset($invoice->fiscal_data['seniat_providence'])
            ? $invoice->fiscal_data['seniat_providence']
            : $issuer['seniat_providence']);

        $lines = $this->buildIssuerHeaderLines(
            topBanner: '                     SENIAT                     ',
            docTitle: '                 FACTURA FISCAL                 ',
            businessName: $invoice->issuer_business_name ?: $issuer['business_name'],
            issuerRif: $invoice->issuer_rif ?: $issuer['rif'],
            issuerAddress: $invoice->issuer_address ?: $issuer['address'],
            issuerPhone: $issuer['phone'],
        );

        $lines[] = 'Factura Nro      : '.$invoice->invoice_number;
        $lines[] = 'Nro de Control   : '.$controlNumber;
        $lines[] = 'Condicion Pago   : '.strtoupper((string) ($invoice->payment_condition ?: 'CONTADO'));
        $lines[] = 'Comanda Nro      : '.($order !== null ? $order->code : 'N/A');
        $lines[] = 'Mesa / Ubicacion : '.($order !== null && $order->diningTable !== null ? $order->diningTable->identifier : 'Barra / Llevar');
        $lines[] = 'Fecha / Hora     : '.($invoice->created_at?->format('d/m/Y H:i:s') ?? now()->format('d/m/Y H:i:s'));

        $lines = array_merge($lines, $this->buildCustomerBlockLines(
            header: 'DATOS FISCALES DEL ADQUIRIENTE / CLIENTE:',
            name: $invoice->customer_name ?: ($customer !== null ? $customer->name : 'Consumidor Final'),
            identification: $invoice->customer_identification ?: (($customer !== null && ! empty($customer->identification_number)) ? $customer->identification_number : 'V-00000000'),
            address: $invoice->customer_address ?: (($customer !== null && ! empty($customer->address)) ? $customer->address : 'Caracas, Distrito Capital'),
            phone: $invoice->customer_phone ?: (($customer !== null && ! empty($customer->phone)) ? $customer->phone : 'N/A'),
        ));

        $itemsSummary = is_array($invoice->fiscal_data) && isset($invoice->fiscal_data['items_tax_summary']) && is_array($invoice->fiscal_data['items_tax_summary'])
            ? $invoice->fiscal_data['items_tax_summary']
            : [];

        if (empty($itemsSummary) && $order !== null) {
            $itemsSummary = $order->items->map(function ($item): array {
                $rate = (float) ($item->tax_rate ?? 16.0);
                $subtotalVal = (float) $item->subtotal;
                $extracted = $this->taxService->extractIncludedTax($subtotalVal, $rate);

                return [
                    'name' => $item->product !== null ? $item->product->name : 'Producto',
                    'quantity' => (int) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'subtotal' => $subtotalVal,
                    'tax_rate' => $rate,
                    'tax_code' => $this->taxService->resolveTaxCode($rate),
                    'tax' => $item->tax !== null ? (float) $item->tax : $extracted['tax'],
                ];
            })->all();
        }

        $lines = array_merge($lines, $this->buildItemsLines($itemsSummary));

        $payments = is_array($invoice->payment_breakdown) ? ($invoice->payment_breakdown['payments'] ?? null) : null;
        $breakdown = is_array($invoice->fiscal_data) && isset($invoice->fiscal_data['tax_breakdown']) && is_array($invoice->fiscal_data['tax_breakdown'])
            ? $invoice->fiscal_data['tax_breakdown']
            : $this->taxService->computeTaxBreakdown(
                items: $itemsSummary,
                subtotal: (float) $invoice->subtotal,
                tax: (float) $invoice->tax,
                discount: (float) ($invoice->discount ?? 0),
                tip: (float) ($invoice->tip ?? 0),
                total: (float) $invoice->total,
                paymentMethod: (string) $invoice->payment_method,
                payments: is_array($payments) ? $payments : null
            );

        $totalVes = (float) $invoice->total;
        $igtfBase = (float) ($breakdown['igtf_base'] ?? 0);
        $igtfAmount = (float) ($invoice->igtf_amount ?: ($breakdown['igtf_amount'] ?? 0));

        $lines = array_merge($lines, $this->buildTaxTotalsLines(
            breakdown: $breakdown,
            subtotal: (float) $invoice->subtotal,
            discount: (float) ($invoice->discount ?? 0),
            tip: (float) ($invoice->tip ?? 0),
            tax: (float) $invoice->tax,
            totalVes: $totalVes,
        ));

        $lines[] = sprintf('Base Imponible IGTF (Divisas) : %15s', number_format($igtfBase, 2));
        $lines[] = sprintf('IGTF (3%% Pagos en Divisas)    : %15s', number_format($igtfAmount, 2));
        if ($igtfAmount > 0.0) {
            $lines[] = sprintf('TOTAL + IGTF (Bs.)            : %15s', number_format($totalVes + $igtfAmount, 2));
        }

        $lines[] = '------------------------------------------------';
        $lines = array_merge($lines, $this->buildExchangeRatesLines($totalVes, $rates['USD'], $rates['EUR']));
        $lines[] = '------------------------------------------------';

        if ($invoice->payment_method === Invoice::METHOD_SPLIT && is_array($payments) && ! empty($payments)) {
            $lines[] = 'Metodo Pago   : MULTIPLES METODOS (PAGO MIXTO)';
            $lines[] = 'Ref / Op ID   : '.($invoice->operation_id ?: 'PAGO-MIXTO');
            $lines[] = '--- Desglose de Pagos Recibidos: ---------------';
            foreach ($payments as $p) {
                $methodKey = (string) ($p['method'] ?? '');
                $pMethodName = $this->gatewayRegistry->has($methodKey)
                    ? $this->gatewayRegistry->get($methodKey)->getLabel()
                    : strtoupper($methodKey ?: 'Otro');
                $pAmt = number_format((float) ($p['amount'] ?? 0), 2);
                $pRef = ! empty($p['reference']) ? ' (Ref: '.$p['reference'].')' : '';
                $lines[] = sprintf('  * %-14s: Bs. %10s%s', mb_substr($pMethodName, 0, 14), $pAmt, $pRef);
            }
        } else {
            $lines[] = 'Metodo Pago   : '.strtoupper((string) $invoice->payment_method);
            $lines[] = 'Moneda Pago   : '.strtoupper((string) ($invoice->currency ?: 'VES'));
            $lines[] = 'Ref / Op ID   : '.($invoice->operation_id ?: 'EFECTIVO');
        }

        $lines[] = sprintf('Monto Recibido : %30s', number_format((float) $invoice->received_amount, 2));
        $lines[] = sprintf('Cambio / Vuelto: %30s', number_format((float) $invoice->change_amount, 2));
        $lines[] = '================================================';
        $lines[] = 'MH / Serial Maq. Fiscal: '.$machineSerial;
        $lines[] = mb_substr($providence, 0, 48);
        $lines[] = '         GRACIAS POR SU PREFERENCIA             ';

        return $this->driver->render("Factura {$invoice->invoice_number}", "Factura-{$invoice->invoice_number}.pdf", $lines);
    }

    /**
     * @param  array<string, mixed>|null  $fiscalData
     * @return array{USD: float, EUR: float}
     */
    protected function resolveDocumentRates(?array $fiscalData, ?float $documentRate, string $currency): array
    {
        $storedRates = is_array($fiscalData) && isset($fiscalData['exchange_rates']) && is_array($fiscalData['exchange_rates'])
            ? $fiscalData['exchange_rates']
            : [];

        $liveRates = $this->currencyService->getAllCurrentRates();
        $currency = strtoupper($currency);

        $usdRate = isset($storedRates['USD']) && (float) $storedRates['USD'] > 0
            ? (float) $storedRates['USD']
            : ($currency === 'USD' && $documentRate !== null && $documentRate > 0 ? $documentRate : (float) ($liveRates['USD'] ?? 45.5));

        $eurRate = isset($storedRates['EUR']) && (float) $storedRates['EUR'] > 0
            ? (float) $storedRates['EUR']
            : ($currency === 'EUR' && $documentRate !== null && $documentRate > 0 ? $documentRate : (float) ($liveRates['EUR'] ?? 49.5));

        return ['USD' => $usdRate, 'EUR' => $eurRate];
    }

    /**
     * @return array<int, string>
     */
    protected function buildIssuerHeaderLines(
        string $topBanner,
        string $docTitle,
        string $businessName,
        string $issuerRif,
        string $issuerAddress,
        string $issuerPhone
    ): array {
        return [
            '================================================',
            $topBanner,
            sprintf('%-48s', mb_substr($businessName, 0, 48)),
            'RIF: '.$issuerRif.' | Tel: '.$issuerPhone,
            sprintf('%-48s', mb_substr($issuerAddress, 0, 48)),
            '================================================',
            $docTitle,
            '================================================',
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function buildCustomerBlockLines(
        string $header,
        string $name,
        string $identification,
        string $address,
        string $phone
    ): array {
        return [
            '------------------------------------------------',
            $header,
            'Cliente          : '.$name,
            'CI / RIF         : '.$identification,
            'Domicilio Fiscal : '.mb_substr($address, 0, 30),
            'Telefono         : '.$phone,
            '------------------------------------------------',
            'CANT  DESCRIPCION              ALIC  SUBTOTAL Bs',
            '------------------------------------------------',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, string>
     */
    protected function buildItemsLines(array $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            $qty = (int) ($item['quantity'] ?? 1);
            $name = mb_substr((string) ($item['name'] ?? 'Producto'), 0, 22);
            $subtotalVal = (float) ($item['subtotal'] ?? 0);
            $rate = (float) ($item['tax_rate'] ?? 16.0);
            $extracted = $this->taxService->extractIncludedTax($subtotalVal, $rate);
            $itemTaxVal = isset($item['tax']) ? (float) $item['tax'] : $extracted['tax'];
            $taxCode = (string) ($item['tax_code'] ?? $this->taxService->resolveTaxCode($rate));

            $lines[] = sprintf('%-4s  %-22s  (%s) %13s', $qty.'x', $name, $taxCode, number_format($subtotalVal, 2));
            $lines[] = sprintf(
                '      (P.Unit: Bs. %s IVA Inc. | IVA %s%%: Bs. %s)',
                number_format((float) ($item['unit_price'] ?? 0), 2),
                number_format($rate, 0),
                number_format($itemTaxVal, 2)
            );
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $breakdown
     * @return array<int, string>
     */
    protected function buildTaxTotalsLines(
        array $breakdown,
        float $subtotal,
        float $discount,
        float $tip,
        float $tax,
        float $totalVes
    ): array {
        $subtotalSinIva = (float) ($breakdown['subtotal_without_tax'] ?? max(0.0, round($subtotal - $tax, 2)));

        $lines = [
            '------------------------------------------------',
            sprintf('EXENTO / EXONERADO (E) 0%%     : %15s', number_format((float) ($breakdown['exempt_amount'] ?? 0), 2)),
            sprintf('BASE IMPONIBLE GRAL (G) 16%%   : %15s', number_format((float) ($breakdown['taxable_base_general'] ?? 0), 2)),
            sprintf('IVA INCLUIDO GRAL (G) 16%%     : %15s', number_format((float) ($breakdown['tax_amount_general'] ?? 0), 2)),
        ];

        if ((float) ($breakdown['taxable_base_reduced'] ?? 0) > 0.0) {
            $lines[] = sprintf('BASE IMPONIBLE RED (R) 8%%     : %15s', number_format((float) $breakdown['taxable_base_reduced'], 2));
            $lines[] = sprintf('IVA INCLUIDO RED (R) 8%%       : %15s', number_format((float) ($breakdown['tax_amount_reduced'] ?? 0), 2));
        }

        if ($discount > 0.0) {
            $lines[] = sprintf('DESCUENTO / BONIFICACION (Bs.): %15s', number_format($discount, 2));
        }

        $lines[] = sprintf('SUBTOTAL SIN IVA (Bs.)        : %15s', number_format($subtotalSinIva, 2));
        $lines[] = sprintf('SUBTOTAL (IVA Incluido) (Bs.) : %15s', number_format($subtotal, 2));

        if ($tip > 0.0) {
            $lines[] = sprintf('SERVICIO / PROPINA (Bs.)      : %15s', number_format($tip, 2));
        }

        $lines[] = '================================================';
        $lines[] = sprintf('TOTAL Bs.                     : %15s', number_format($totalVes, 2));
        $lines[] = sprintf('DEL TOTAL CORRESPONDE A IVA   : %15s', number_format($tax, 2));
        $lines[] = '------------------------------------------------';

        return $lines;
    }

    /**
     * @return array<int, string>
     */
    protected function buildExchangeRatesLines(float $totalVes, float $usdRate, float $eurRate): array
    {
        $totalUsd = $usdRate > 0 ? round($totalVes / $usdRate, 2) : 0.0;
        $totalEur = $eurRate > 0 ? round($totalVes / $eurRate, 2) : 0.0;

        return [
            sprintf('Tasa BCV USD (Bs. %6s)     : %15s', number_format($usdRate, 2), '$'.number_format($totalUsd, 2)),
            sprintf('Tasa BCV EUR (Bs. %6s)     : %15s', number_format($eurRate, 2), 'EUR '.number_format($totalEur, 2)),
        ];
    }
}
