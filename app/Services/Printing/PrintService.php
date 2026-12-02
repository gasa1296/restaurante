<?php

namespace App\Services\Printing;

use App\Models\Invoice;
use App\Models\Prebill;
use App\Models\Setting;
use App\Services\Currency\ExchangeRateService;
use Illuminate\Http\Response;

class PrintService
{
    /**
     * Get print metadata for a newly generated Prebill according to configured print method.
     *
     * @return array{type: string, id: int, code: string, method: string, url: string}
     */
    public function getPrebillPrintData(Prebill $prebill): array
    {
        $method = Setting::getInvoicePrintMethod();

        return [
            'type' => 'prebill',
            'id' => $prebill->id,
            'code' => $prebill->code,
            'method' => $method,
            'url' => route('pos.prebills.print', ['prebill' => $prebill->id, 'format' => $method]),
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
     * Render a Prebill document according to the configured print method (PDF),
     * following the same Venezuelan structure as the fiscal invoice.
     */
    public function renderPrebill(Prebill $prebill): Response
    {
        $prebill->loadMissing(['order.diningTable', 'order.customer', 'order.items.product', 'user', 'customer']);
        $issuer = Setting::getFiscalIssuerData();
        $rates = app(ExchangeRateService::class)->getAllCurrentRates();
        $usdRate = (float) ($prebill->exchange_rate ?: ($rates['USD'] ?? 45.5));
        $eurRate = (float) ($rates['EUR'] ?? 49.5);

        $businessName = $prebill->issuer_business_name ?: $issuer['business_name'];
        $issuerRif = $prebill->issuer_rif ?: $issuer['rif'];
        $issuerAddress = $prebill->issuer_address ?: $issuer['address'];
        $issuerPhone = $issuer['phone'];

        $customerName = $prebill->customer_name ?: ($prebill->customer?->name ?? $prebill->order?->customer?->name ?? 'Consumidor Final');
        $customerId = $prebill->customer_identification ?: ($prebill->customer?->identification_number ?? $prebill->order?->customer?->identification_number ?? 'V-00000000');
        $customerAddress = $prebill->customer_address ?: ($prebill->customer?->address ?? $prebill->order?->customer?->address ?? 'Caracas, Distrito Capital');
        $customerPhone = $prebill->customer_phone ?: ($prebill->customer?->phone ?? $prebill->order?->customer?->phone ?? 'N/A');

        $lines = [
            '================================================',
            '              DOCUMENTO NO FISCAL               ',
            sprintf('%-48s', mb_substr($businessName, 0, 48)),
            'RIF: '.$issuerRif.' | Tel: '.$issuerPhone,
            sprintf('%-48s', mb_substr($issuerAddress, 0, 48)),
            '================================================',
            '            PRECUENTA - NO FISCAL               ',
            '================================================',
            'Precuenta Nro    : '.$prebill->code,
            'Comanda Nro      : '.($prebill->order?->code ?? 'N/A'),
            'Mesa / Ubicacion : '.($prebill->order?->diningTable?->identifier ?? 'Barra / Llevar'),
            'Atendido por     : '.($prebill->user?->name ?? 'Caja'),
            'Fecha / Hora     : '.($prebill->created_at?->format('d/m/Y H:i:s') ?? now()->format('d/m/Y H:i:s')),
            '------------------------------------------------',
            'DATOS DEL CLIENTE / ADQUIRIENTE:',
            'Cliente          : '.$customerName,
            'CI / RIF         : '.$customerId,
            'Domicilio Fiscal : '.mb_substr($customerAddress, 0, 30),
            'Telefono         : '.$customerPhone,
            '------------------------------------------------',
            'CANT  DESCRIPCION              ALIC  SUBTOTAL Bs',
            '------------------------------------------------',
        ];

        $snapshot = is_array($prebill->snapshot) ? $prebill->snapshot : [];
        foreach ($snapshot as $item) {
            $qty = (int) ($item['quantity'] ?? 1);
            $name = mb_substr((string) ($item['name'] ?? 'Producto'), 0, 22);
            $subtotalVal = (float) ($item['subtotal'] ?? 0);
            $subtotal = number_format($subtotalVal, 2);
            $rate = (float) ($item['tax_rate'] ?? 16.0);
            $itemTaxVal = isset($item['tax']) ? (float) $item['tax'] : round($subtotalVal * ($rate / 100), 2);
            $taxCode = $item['tax_code'] ?? Invoice::resolveTaxCode($rate);
            $taxRateStr = number_format($rate, 0);
            $lines[] = sprintf('%-4s  %-22s  (%s) %13s', $qty.'x', $name, $taxCode, $subtotal);
            $lines[] = sprintf('      (P.Unit: Bs. %s IVA Inc. | IVA %s%%: Bs. %s)', number_format((float) ($item['unit_price'] ?? 0), 2), $taxRateStr, number_format($itemTaxVal, 2));
        }

        $breakdown = $prebill->fiscal_data['tax_breakdown'] ?? Invoice::computeTaxBreakdown(
            items: $snapshot,
            subtotal: (float) $prebill->subtotal,
            tax: (float) $prebill->tax,
            discount: (float) ($prebill->discount ?? 0),
            tip: (float) ($prebill->tip ?? 0),
            total: (float) $prebill->total
        );

        $totalVes = (float) $prebill->total;
        $totalUsd = $usdRate > 0 ? round($totalVes / $usdRate, 2) : 0.0;
        $totalEur = $eurRate > 0 ? round($totalVes / $eurRate, 2) : 0.0;
        $igtfRef = round($totalVes * 0.03, 2);
        $subtotalSinIva = (float) ($breakdown['subtotal_without_tax'] ?? max(0.0, round((float) $prebill->subtotal - (float) $prebill->tax, 2)));

        $lines[] = '------------------------------------------------';
        $lines[] = sprintf('EXENTO / EXONERADO (E) 0%%     : %15s', number_format((float) ($breakdown['exempt_amount'] ?? 0), 2));
        $lines[] = sprintf('BASE IMPONIBLE GRAL (G) 16%%   : %15s', number_format((float) ($breakdown['taxable_base_general'] ?? 0), 2));
        $lines[] = sprintf('IVA INCLUIDO GRAL (G) 16%%     : %15s', number_format((float) ($breakdown['tax_amount_general'] ?? 0), 2));

        if ((float) ($breakdown['taxable_base_reduced'] ?? 0) > 0) {
            $lines[] = sprintf('BASE IMPONIBLE RED (R) 8%%     : %15s', number_format((float) $breakdown['taxable_base_reduced'], 2));
            $lines[] = sprintf('IVA INCLUIDO RED (R) 8%%       : %15s', number_format((float) ($breakdown['tax_amount_reduced'] ?? 0), 2));
        }

        if ((float) ($prebill->discount ?? 0) > 0) {
            $lines[] = sprintf('DESCUENTO / BONIFICACION (Bs.): %15s', number_format((float) $prebill->discount, 2));
        }

        $lines[] = sprintf('SUBTOTAL SIN IVA (Bs.)        : %15s', number_format($subtotalSinIva, 2));
        $lines[] = sprintf('SUBTOTAL (IVA Incluido) (Bs.) : %15s', number_format((float) $prebill->subtotal, 2));

        if ((float) ($prebill->tip ?? 0) > 0) {
            $lines[] = sprintf('SERVICIO / PROPINA (Bs.)      : %15s', number_format((float) $prebill->tip, 2));
        }

        $lines[] = '================================================';
        $lines[] = sprintf('TOTAL Bs.                     : %15s', number_format($totalVes, 2));
        $lines[] = sprintf('DEL TOTAL CORRESPONDE A IVA   : %15s', number_format((float) $prebill->tax, 2));
        $lines[] = '------------------------------------------------';
        $lines[] = sprintf('IGTF (3%% si paga en Divisas)  : %15s', number_format($igtfRef, 2));
        $lines[] = sprintf('Tasa BCV USD (Bs. %6s)     : %15s', number_format($usdRate, 2), '$'.number_format($totalUsd, 2));
        $lines[] = sprintf('Tasa BCV EUR (Bs. %6s)     : %15s', number_format($eurRate, 2), 'EUR '.number_format($totalEur, 2));
        $lines[] = '================================================';
        $lines[] = '   ESTE DOCUMENTO NO TIENE VALIDEZ FISCAL       ';
        $lines[] = '  SIN DERECHO A CREDITO FISCAL - EXIJA FACTURA  ';

        $pdfContent = $this->generateSimplePdf("Precuenta {$prebill->code}", $lines);

        return response($pdfContent, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Precuenta-'.$prebill->code.'.pdf"',
        ]);
    }

    /**
     * Render a Venezuelan SENIAT compliant Invoice document according to the configured print method (PDF).
     */
    public function renderInvoice(Invoice $invoice): Response
    {
        $invoice->loadMissing(['order.diningTable', 'order.items.product', 'customer']);
        $issuer = Setting::getFiscalIssuerData();
        $rates = app(ExchangeRateService::class)->getAllCurrentRates();
        $usdRate = (float) ($invoice->exchange_rate ?: ($rates['USD'] ?? 45.5));
        $eurRate = (float) ($rates['EUR'] ?? 49.5);

        $businessName = $invoice->issuer_business_name ?: $issuer['business_name'];
        $issuerRif = $invoice->issuer_rif ?: $issuer['rif'];
        $issuerAddress = $invoice->issuer_address ?: $issuer['address'];
        $issuerPhone = $issuer['phone'];
        $controlNumber = $invoice->control_number ?: ('00-'.str_pad((string) $invoice->id, 8, '0', STR_PAD_LEFT));
        $machineSerial = $invoice->fiscal_machine_serial ?: $issuer['fiscal_machine_serial'];
        $providence = $invoice->fiscal_data['seniat_providence'] ?? $issuer['seniat_providence'];

        $customerName = $invoice->customer_name ?: ($invoice->customer?->name ?? 'Consumidor Final');
        $customerId = $invoice->customer_identification ?: ($invoice->customer?->identification_number ?? 'V-00000000');
        $customerAddress = $invoice->customer_address ?: ($invoice->customer?->address ?? 'Caracas, Distrito Capital');
        $customerPhone = $invoice->customer_phone ?: ($invoice->customer?->phone ?? 'N/A');

        $lines = [
            '================================================',
            '                     SENIAT                     ',
            sprintf('%-48s', mb_substr($businessName, 0, 48)),
            'RIF: '.$issuerRif.' | Tel: '.$issuerPhone,
            sprintf('%-48s', mb_substr($issuerAddress, 0, 48)),
            '================================================',
            '                 FACTURA FISCAL                 ',
            '================================================',
            'Factura Nro      : '.$invoice->invoice_number,
            'Nro de Control   : '.$controlNumber,
            'Condicion Pago   : '.strtoupper((string) ($invoice->payment_condition ?: 'CONTADO')),
            'Comanda Nro      : '.($invoice->order?->code ?? 'N/A'),
            'Mesa / Ubicacion : '.($invoice->order?->diningTable?->identifier ?? 'Barra / Llevar'),
            'Fecha / Hora     : '.($invoice->created_at?->format('d/m/Y H:i:s') ?? now()->format('d/m/Y H:i:s')),
            '------------------------------------------------',
            'DATOS FISCALES DEL ADQUIRIENTE / CLIENTE:',
            'Cliente          : '.$customerName,
            'CI / RIF         : '.$customerId,
            'Domicilio Fiscal : '.mb_substr($customerAddress, 0, 30),
            'Telefono         : '.$customerPhone,
            '------------------------------------------------',
            'CANT  DESCRIPCION              ALIC  SUBTOTAL Bs',
            '------------------------------------------------',
        ];

        $itemsSummary = $invoice->fiscal_data['items_tax_summary'] ?? null;
        $normalizedItems = [];

        if (is_array($itemsSummary) && count($itemsSummary) > 0) {
            foreach ($itemsSummary as $item) {
                $qty = (int) ($item['quantity'] ?? 1);
                $name = mb_substr((string) ($item['name'] ?? 'Producto'), 0, 22);
                $subtotalVal = (float) ($item['subtotal'] ?? 0);
                $subtotal = number_format($subtotalVal, 2);
                $rate = (float) ($item['tax_rate'] ?? 16.0);
                $itemTaxVal = isset($item['tax']) ? (float) $item['tax'] : round($subtotalVal * ($rate / 100), 2);
                $taxCode = $item['tax_code'] ?? Invoice::resolveTaxCode($rate);
                $taxRate = number_format($rate, 0);
                $lines[] = sprintf('%-4s  %-22s  (%s) %13s', $qty.'x', $name, $taxCode, $subtotal);
                $lines[] = sprintf('      (P.Unit: Bs. %s IVA Inc. | IVA %s%%: Bs. %s)', number_format((float) ($item['unit_price'] ?? 0), 2), $taxRate, number_format($itemTaxVal, 2));
                $normalizedItems[] = $item;
            }
        } elseif ($invoice->order) {
            foreach ($invoice->order->items as $item) {
                $qty = (int) $item->quantity;
                $name = mb_substr((string) ($item->product?->name ?? 'Producto'), 0, 22);
                $subtotalVal = (float) $item->subtotal;
                $subtotal = number_format($subtotalVal, 2);
                $rate = (float) ($item->tax_rate ?? 16.0);
                $itemTaxVal = (float) ($item->tax ?? round($subtotalVal * ($rate / 100), 2));
                $taxCode = Invoice::resolveTaxCode($rate);
                $taxRate = number_format($rate, 0);
                $lines[] = sprintf('%-4s  %-22s  (%s) %13s', $qty.'x', $name, $taxCode, $subtotal);
                $lines[] = sprintf('      (P.Unit: Bs. %s IVA Inc. | IVA %s%%: Bs. %s)', number_format((float) $item->unit_price, 2), $taxRate, number_format($itemTaxVal, 2));
                $normalizedItems[] = [
                    'quantity' => $qty,
                    'unit_price' => (float) $item->unit_price,
                    'subtotal' => $subtotalVal,
                    'tax_rate' => $rate,
                    'tax' => $itemTaxVal,
                ];
            }
        }

        $payments = $invoice->payment_breakdown['payments'] ?? null;
        $breakdown = $invoice->fiscal_data['tax_breakdown'] ?? Invoice::computeTaxBreakdown(
            items: $normalizedItems,
            subtotal: (float) $invoice->subtotal,
            tax: (float) $invoice->tax,
            discount: (float) ($invoice->discount ?? 0),
            tip: (float) ($invoice->tip ?? 0),
            total: (float) $invoice->total,
            paymentMethod: (string) $invoice->payment_method,
            payments: is_array($payments) ? $payments : null
        );

        $totalVes = (float) $invoice->total;
        $totalUsd = $usdRate > 0 ? round($totalVes / $usdRate, 2) : 0.0;
        $totalEur = $eurRate > 0 ? round($totalVes / $eurRate, 2) : 0.0;
        $igtfBase = (float) ($breakdown['igtf_base'] ?? 0);
        $igtfAmount = (float) ($invoice->igtf_amount ?: ($breakdown['igtf_amount'] ?? 0));
        $subtotalSinIva = (float) ($breakdown['subtotal_without_tax'] ?? max(0.0, round((float) $invoice->subtotal - (float) $invoice->tax, 2)));

        $lines[] = '------------------------------------------------';
        $lines[] = sprintf('EXENTO / EXONERADO (E) 0%%     : %15s', number_format((float) ($invoice->exempt_amount ?: ($breakdown['exempt_amount'] ?? 0)), 2));
        $lines[] = sprintf('BASE IMPONIBLE GRAL (G) 16%%   : %15s', number_format((float) ($breakdown['taxable_base_general'] ?? $invoice->taxable_base ?: $subtotalSinIva), 2));
        $lines[] = sprintf('IVA INCLUIDO GRAL (G) 16%%     : %15s', number_format((float) ($breakdown['tax_amount_general'] ?? $invoice->tax), 2));

        if ((float) ($breakdown['taxable_base_reduced'] ?? 0) > 0) {
            $lines[] = sprintf('BASE IMPONIBLE RED (R) 8%%     : %15s', number_format((float) $breakdown['taxable_base_reduced'], 2));
            $lines[] = sprintf('IVA INCLUIDO RED (R) 8%%       : %15s', number_format((float) ($breakdown['tax_amount_reduced'] ?? 0), 2));
        }

        if ((float) ($invoice->discount ?? 0) > 0) {
            $lines[] = sprintf('DESCUENTO / BONIFICACION (Bs.): %15s', number_format((float) $invoice->discount, 2));
        }

        $lines[] = sprintf('SUBTOTAL SIN IVA (Bs.)        : %15s', number_format($subtotalSinIva, 2));
        $lines[] = sprintf('SUBTOTAL (IVA Incluido) (Bs.) : %15s', number_format((float) $invoice->subtotal, 2));

        if ((float) ($invoice->tip ?? 0) > 0) {
            $lines[] = sprintf('SERVICIO / PROPINA (Bs.)      : %15s', number_format((float) $invoice->tip, 2));
        }

        $lines[] = '================================================';
        $lines[] = sprintf('TOTAL Bs.                     : %15s', number_format($totalVes, 2));
        $lines[] = sprintf('DEL TOTAL CORRESPONDE A IVA   : %15s', number_format((float) $invoice->tax, 2));
        $lines[] = '------------------------------------------------';
        $lines[] = sprintf('Base Imponible IGTF (Divisas) : %15s', number_format($igtfBase, 2));
        $lines[] = sprintf('IGTF (3%% Pagos en Divisas)    : %15s', number_format($igtfAmount, 2));
        if ($igtfAmount > 0) {
            $lines[] = sprintf('TOTAL + IGTF (Bs.)            : %15s', number_format($totalVes + $igtfAmount, 2));
        }
        $lines[] = '------------------------------------------------';
        $lines[] = sprintf('Tasa BCV USD (Bs. %6s)     : %15s', number_format($usdRate, 2), '$'.number_format($totalUsd, 2));
        $lines[] = sprintf('Tasa BCV EUR (Bs. %6s)     : %15s', number_format($eurRate, 2), 'EUR '.number_format($totalEur, 2));
        $lines[] = '------------------------------------------------';

        if ($invoice->payment_method === Invoice::METHOD_SPLIT && ! empty($invoice->payment_breakdown['payments'])) {
            $lines[] = 'Metodo Pago   : MULTIPLES METODOS (PAGO MIXTO)';
            $lines[] = 'Ref / Op ID   : '.($invoice->operation_id ?: 'PAGO-MIXTO');
            $lines[] = '--- Desglose de Pagos Recibidos: ---------------';
            foreach ($invoice->payment_breakdown['payments'] as $p) {
                $pMethodName = match ($p['method'] ?? '') {
                    'cash' => 'Efectivo Bs.',
                    'cash_usd' => 'Efectivo USD',
                    'cash_eur' => 'Efectivo EUR',
                    'card' => 'Tarjeta',
                    'pago_movil' => 'Pago Movil',
                    'cashea' => 'Cashea',
                    'binance_pay' => 'Binance Pay',
                    'transfer' => 'Transferencia',
                    default => strtoupper((string) ($p['method'] ?? 'Otro')),
                };
                $pAmt = number_format((float) ($p['amount'] ?? 0), 2);
                $pRef = ! empty($p['reference']) ? ' (Ref: '.$p['reference'].')' : '';
                $lines[] = sprintf('  * %-14s: Bs. %10s%s', mb_substr($pMethodName, 0, 14), $pAmt, $pRef);
            }
        } else {
            $lines[] = 'Metodo Pago   : '.strtoupper((string) $invoice->payment_method);
            $lines[] = 'Moneda Pago   : '.strtoupper((string) ($invoice->currency ?? 'VES'));
            $lines[] = 'Ref / Op ID   : '.($invoice->operation_id ?: 'EFECTIVO');
        }

        $lines[] = sprintf('Monto Recibido : %30s', number_format((float) $invoice->received_amount, 2));
        $lines[] = sprintf('Cambio / Vuelto: %30s', number_format((float) $invoice->change_amount, 2));
        $lines[] = '================================================';
        $lines[] = 'MH / Serial Maq. Fiscal: '.$machineSerial;
        $lines[] = mb_substr($providence, 0, 48);
        $lines[] = '         GRACIAS POR SU PREFERENCIA             ';

        $pdfContent = $this->generateSimplePdf("Factura {$invoice->invoice_number}", $lines);

        return response($pdfContent, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Factura-'.$invoice->invoice_number.'.pdf"',
        ]);
    }

    /**
     * Generate a valid PDF 1.4 binary document from text lines using Courier font.
     *
     * @param  array<int, string>  $lines
     */
    protected function generateSimplePdf(string $title, array $lines): string
    {
        $pageWidth = 300;
        $lineHeight = 13;
        $pageHeight = max(450, (count($lines) + 6) * $lineHeight);

        $streamLines = [
            'BT',
            '/F1 9 Tf',
        ];

        $y = $pageHeight - 30;
        foreach ($lines as $line) {
            $encoded = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $line);
            if ($encoded === false) {
                $encoded = $line;
            }
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $encoded);
            $streamLines[] = sprintf('1 0 0 1 18 %d Tm (%s) Tj', $y, $escaped);
            $y -= $lineHeight;
        }
        $streamLines[] = 'ET';

        $streamContent = implode("\n", $streamLines);
        $streamLength = strlen($streamContent);

        $escapedTitle = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $title);

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objects[3] = sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            $pageWidth,
            $pageHeight
        );
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>';
        $objects[5] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", $streamLength, $streamContent);
        $objects[6] = sprintf('<< /Title (%s) /Producer (Restaurant POS PDF Generator) >>', $escapedTitle);

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R /Info 6 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }
}
