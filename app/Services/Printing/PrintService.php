<?php

namespace App\Services\Printing;

use App\Contracts\Printing\PrintDriverInterface;
use App\Models\Invoice;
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
     * Get print metadata for a newly generated Invoice according to configured print method.
     * PDF printing is reserved exclusively for fiscal invoices (Art. 49 Prov. 0071 / Art. 47 Prov. 00093).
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
     * Render a Venezuelan SENIAT compliant Invoice document according to the configured print driver.
     */
    public function renderInvoice(Invoice $invoice, bool $isCopy = false, int $copyNumber = 0): Response
    {
        $invoice->loadMissing(['order.diningTable', 'order.items.product', 'customer']);
        $issuer = Setting::getFiscalIssuerData();
        $fiscalData = is_array($invoice->fiscal_data) ? $invoice->fiscal_data : [];
        $rates = $this->resolveDocumentRates($fiscalData, $invoice->exchange_rate, (string) ($invoice->currency ?: 'VES'));
        $rateDate = isset($fiscalData['exchange_rates']['rate_date']) && is_string($fiscalData['exchange_rates']['rate_date']) && $fiscalData['exchange_rates']['rate_date'] !== ''
            ? $fiscalData['exchange_rates']['rate_date']
            : $this->currencyService->getLatestRateDate();

        $order = $invoice->order;
        $customer = $invoice->customer;
        $controlNumber = $invoice->control_number ?: ('00-'.str_pad((string) $invoice->id, 8, '0', STR_PAD_LEFT));
        $machineSerial = $invoice->fiscal_machine_serial ?: $issuer['fiscal_machine_serial'];
        $providence = isset($fiscalData['seniat_providence']) && is_string($fiscalData['seniat_providence']) && $fiscalData['seniat_providence'] !== ''
            ? $fiscalData['seniat_providence']
            : $issuer['seniat_providence'];
        $emissionMode = isset($fiscalData['emission_mode']) && is_string($fiscalData['emission_mode']) && $fiscalData['emission_mode'] !== ''
            ? $fiscalData['emission_mode']
            : $issuer['emission_mode'];
        $controlRange = isset($fiscalData['control_number_range']) && is_string($fiscalData['control_number_range']) && $fiscalData['control_number_range'] !== ''
            ? $fiscalData['control_number_range']
            : $issuer['control_number_range'];
        /** @var array<string, mixed> $printerData */
        $printerData = is_array($fiscalData['authorized_printer'] ?? null) ? $fiscalData['authorized_printer'] : [];
        $printerName = (string) ($printerData['name'] ?? $issuer['authorized_printer_name']);
        $printerRif = (string) ($printerData['rif'] ?? $issuer['authorized_printer_rif']);
        $printerProvidence = (string) ($printerData['providence'] ?? $issuer['authorized_printer_providence']);
        $printerDate = (string) ($printerData['elaboration_date'] ?? $issuer['authorized_printer_date']);

        $emittedAt = $invoice->created_at ?? now();
        $emittedDate = isset($fiscalData['emitted_date']) && is_string($fiscalData['emitted_date']) && $fiscalData['emitted_date'] !== ''
            ? $fiscalData['emitted_date']
            : $emittedAt->format('d/m/Y');
        $emittedTime = isset($fiscalData['emitted_time']) && is_string($fiscalData['emitted_time']) && $fiscalData['emitted_time'] !== ''
            ? $fiscalData['emitted_time']
            : $emittedAt->format('H:i:s');

        $docStatusBanner = $isCopy
            ? 'COPIA - SIN DERECHO A CREDITO FISCAL'
            : 'ORIGINAL';

        $lines = $this->buildIssuerHeaderLines(
            topBanner: '                     SENIAT                     ',
            docTitle: '                    FACTURA                     ',
            statusBanner: $docStatusBanner,
            businessName: $invoice->issuer_business_name ?: $issuer['business_name'],
            issuerRif: $invoice->issuer_rif ?: $issuer['rif'],
            issuerAddress: $invoice->issuer_address ?: $issuer['address'],
            issuerPhone: $issuer['phone'],
        );

        if ($isCopy && $copyNumber > 0) {
            $lines[] = 'Ejemplar         : COPIA NRO '.$copyNumber;
        }
        $lines[] = 'Factura Nro      : '.$invoice->invoice_number;
        $lines[] = 'Nro de Control   : '.$controlNumber;
        $lines[] = 'Condicion Pago   : '.strtoupper((string) ($invoice->payment_condition ?: 'CONTADO'));
        $lines[] = 'Comanda Nro      : '.($order !== null ? $order->code : 'N/A');
        $lines[] = 'Mesa / Ubicacion : '.($order !== null && $order->diningTable !== null ? $order->diningTable->identifier : 'Barra / Llevar');
        $lines[] = 'Fecha Emision    : '.$emittedDate;
        $lines[] = 'Hora Emision     : '.$emittedTime;

        $lines = array_merge($lines, $this->buildCustomerBlockLines(
            header: 'DATOS FISCALES DEL ADQUIRIENTE / RECEPTOR:',
            name: $invoice->customer_name ?: ($customer !== null ? $customer->name : 'Consumidor Final'),
            identification: $invoice->customer_identification ?: (($customer !== null && ! empty($customer->identification_number)) ? $customer->identification_number : 'V-00000000'),
            address: $invoice->customer_address ?: (($customer !== null && ! empty($customer->address)) ? $customer->address : 'Caracas, Distrito Capital'),
            phone: $invoice->customer_phone ?: (($customer !== null && ! empty($customer->phone)) ? $customer->phone : 'N/A'),
        ));

        $itemsSummary = isset($fiscalData['items_tax_summary']) && is_array($fiscalData['items_tax_summary'])
            ? $fiscalData['items_tax_summary']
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
        $isSpecialTaxpayer = array_key_exists('is_special_taxpayer', $fiscalData)
            ? (bool) $fiscalData['is_special_taxpayer']
            : $issuer['is_special_taxpayer'];
        $breakdown = isset($fiscalData['tax_breakdown']) && is_array($fiscalData['tax_breakdown'])
            ? $fiscalData['tax_breakdown']
            : $this->taxService->computeTaxBreakdown(
                items: $itemsSummary,
                subtotal: (float) $invoice->subtotal,
                tax: (float) $invoice->tax,
                discount: (float) ($invoice->discount ?? 0),
                tip: (float) ($invoice->tip ?? 0),
                total: (float) $invoice->total,
                paymentMethod: (string) $invoice->payment_method,
                payments: is_array($payments) ? $payments : null,
                applyIgtf: $isSpecialTaxpayer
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

        if ($igtfAmount > 0.0) {
            $lines[] = sprintf('BASE IMP. IGTF (Divisas)      : %15s', number_format($igtfBase, 2));
            $lines[] = sprintf('IGTF (3%% Agente Percepcion)   : %15s', number_format($igtfAmount, 2));
            $lines[] = sprintf('TOTAL A PAGAR (Bs. + IGTF)    : %15s', number_format($totalVes + $igtfAmount, 2));
            $lines[] = '------------------------------------------------';
        }

        $lines = array_merge($lines, $this->buildExchangeRatesLines($totalVes + $igtfAmount, $rates['USD'], $rates['EUR'], $rateDate, $totalVes, $igtfAmount > 0.0));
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
                $pBank = ! empty($p['bank']) ? ' ['.$p['bank'].']' : '';
                $pRef = ! empty($p['reference']) ? ' (Ref: '.$p['reference'].')' : '';
                foreach ($this->wrapLine(sprintf('  * %-14s: Bs. %10s%s%s', mb_substr($pMethodName, 0, 14), $pAmt, $pBank, $pRef)) as $wrapped) {
                    $lines[] = $wrapped;
                }
            }
        } else {
            $methodKey = (string) $invoice->payment_method;
            $methodLabel = $this->gatewayRegistry->has($methodKey)
                ? $this->gatewayRegistry->get($methodKey)->getLabel()
                : strtoupper($methodKey);
            $lines[] = 'Metodo Pago   : '.$methodLabel;
            $paymentBank = is_array($invoice->payment_breakdown)
                ? trim((string) ($invoice->payment_breakdown['bank'] ?? ($invoice->payment_breakdown['details']['bank'] ?? '')))
                : '';
            if ($paymentBank !== '') {
                $lines[] = 'Banco Receptor: '.$paymentBank;
            }
            $lines[] = 'Moneda Pago   : '.strtoupper((string) ($invoice->currency ?: 'VES'));
            $lines[] = 'Ref / Op ID   : '.($invoice->operation_id ?: 'EFECTIVO');
        }

        $lines[] = sprintf('Monto Recibido : %30s', number_format((float) $invoice->received_amount, 2));
        $lines[] = sprintf('Cambio / Vuelto: %30s', number_format((float) $invoice->change_amount, 2));
        $lines[] = '================================================';

        if (in_array($emissionMode, [Setting::EMISSION_MODE_AUTHORIZED_PRINTER, Setting::EMISSION_MODE_DIGITAL_PRINTER], true)) {
            $lines = array_merge($lines, $this->wrapLine('Rango Control: '.$controlRange));
            $lines = array_merge($lines, $this->wrapLine('Imprenta: '.$printerName.' | RIF: '.$printerRif));
            $lines = array_merge($lines, $this->wrapLine('Autorizacion: '.$printerProvidence));
            $lines[] = 'Fecha Elaboracion: '.$printerDate;
        } else {
            $lines[] = 'MH / Serial Maq. Fiscal: '.$machineSerial;
        }

        $lines = array_merge($lines, $this->wrapLine($providence));
        if ($isCopy) {
            $lines[] = '*** COPIA - SIN DERECHO A CREDITO FISCAL ***';
        } else {
            $lines[] = '         GRACIAS POR SU PREFERENCIA             ';
        }

        $suffix = $isCopy ? '-COPIA' : '';

        return $this->driver->render("Factura {$invoice->invoice_number}", "Factura-{$invoice->invoice_number}{$suffix}.pdf", $lines);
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
     * Wrap a text string into multiple lines without truncating fiscal data.
     *
     * @return list<string>
     */
    protected function wrapLine(string $text, int $width = 48): array
    {
        $clean = trim($text);
        if ($clean === '') {
            return [];
        }

        $wrapped = wordwrap($clean, $width, "\n", true);

        return array_map('trim', explode("\n", $wrapped));
    }

    /**
     * @return array<int, string>
     */
    protected function buildIssuerHeaderLines(
        string $topBanner,
        string $docTitle,
        string $statusBanner,
        string $businessName,
        string $issuerRif,
        string $issuerAddress,
        string $issuerPhone
    ): array {
        $lines = [
            '================================================',
            $topBanner,
        ];

        $lines = array_merge($lines, $this->wrapLine($businessName));
        $lines[] = 'RIF: '.$issuerRif.' | Tel: '.$issuerPhone;
        $lines = array_merge($lines, $this->wrapLine($issuerAddress));
        $lines[] = '================================================';
        $lines[] = $docTitle;
        $lines[] = $statusBanner;
        $lines[] = '================================================';

        return $lines;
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
        $lines = [
            '------------------------------------------------',
            $header,
        ];
        $lines = array_merge($lines, $this->wrapLine('Cliente          : '.$name));
        $lines[] = 'CI / RIF / Pasap.: '.$identification;
        $lines = array_merge($lines, $this->wrapLine('Domicilio Fiscal : '.$address));
        $lines[] = 'Telefono         : '.$phone;
        $lines[] = '------------------------------------------------';
        $lines[] = 'CANT  DESCRIPCION              ALIC  SUBTOTAL Bs';
        $lines[] = '------------------------------------------------';

        return $lines;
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

        if ((float) ($breakdown['taxable_base_additional'] ?? 0) > 0.0) {
            $lines[] = sprintf('BASE IMPONIBLE ADIC (A) 31%%   : %15s', number_format((float) $breakdown['taxable_base_additional'], 2));
            $lines[] = sprintf('IVA INCLUIDO ADIC (A) 31%%     : %15s', number_format((float) ($breakdown['tax_amount_additional'] ?? 0), 2));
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
    protected function buildExchangeRatesLines(
        float $grandTotalVes,
        float $usdRate,
        float $eurRate,
        string $rateDate = '',
        float $baseTotalVes = 0.0,
        bool $hasIgtf = false
    ): array {
        $totalUsd = $usdRate > 0 ? round($grandTotalVes / $usdRate, 2) : 0.0;
        $totalEur = $eurRate > 0 ? round($grandTotalVes / $eurRate, 2) : 0.0;
        $dateSuffix = $rateDate !== '' ? " ({$rateDate})" : '';

        $lines = [
            'EQUIVALENCIA DIVISAS (TASA OFICIAL BCV)'.$dateSuffix,
            sprintf('Tasa USD BCV: Bs. %-8s | Total: $%-10s', number_format($usdRate, 2), number_format($totalUsd, 2)),
            sprintf('Tasa EUR BCV: Bs. %-8s | Total: EUR %-8s', number_format($eurRate, 2), number_format($totalEur, 2)),
        ];

        if ($hasIgtf && $baseTotalVes > 0.0 && $usdRate > 0.0) {
            $lines[] = sprintf('Base Factura USD: $%-8s (sin IGTF)', number_format(round($baseTotalVes / $usdRate, 2), 2));
        }

        return $lines;
    }
}
