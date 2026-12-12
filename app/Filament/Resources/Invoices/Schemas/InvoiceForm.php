<?php

namespace App\Filament\Resources\Invoices\Schemas;

use App\Models\Invoice;
use App\Models\Setting;
use App\Services\Billing\TaxCalculationService;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class InvoiceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identificación del Documento Fiscal y Datos del Emisor (SENIAT - Venezuela)')
                    ->description('Providencia Administrativa SENIAT N° SNAT/2011/00071 — Datos del contribuyente emisor y numeración de control')
                    ->schema([
                        Grid::make(4)->schema([
                            TextInput::make('invoice_number')
                                ->label('N° de Factura')
                                ->disabled(),
                            TextInput::make('control_number')
                                ->label('N° de Control Fiscal (SENIAT)')
                                ->formatStateUsing(fn ($state, ?Invoice $record): string => (string) ($state ?: ($record ? '00-'.str_pad((string) $record->id, 8, '0', STR_PAD_LEFT) : '00-00000001')))
                                ->disabled(),
                            TextInput::make('fiscal_machine_serial')
                                ->label('Serial Máquina Fiscal / Imprenta')
                                ->formatStateUsing(fn ($state): string => (string) ($state ?: Setting::getFiscalIssuerData()['fiscal_machine_serial']))
                                ->disabled(),
                            DateTimePicker::make('created_at')
                                ->label('Fecha y Hora de Emisión')
                                ->disabled(),
                        ]),
                        Grid::make(4)->schema([
                            TextInput::make('issuer_business_name')
                                ->label('Razón Social del Emisor')
                                ->formatStateUsing(fn ($state): string => (string) ($state ?: Setting::getFiscalIssuerData()['business_name']))
                                ->columnSpan(2)
                                ->disabled(),
                            TextInput::make('issuer_rif')
                                ->label('RIF del Emisor')
                                ->formatStateUsing(fn ($state): string => (string) ($state ?: Setting::getFiscalIssuerData()['rif']))
                                ->disabled(),
                            TextInput::make('payment_condition')
                                ->label('Condición de Operación')
                                ->formatStateUsing(fn ($state): string => strtoupper((string) ($state ?: 'CONTADO')))
                                ->disabled(),
                        ]),
                        Grid::make(3)->schema([
                            TextInput::make('issuer_address')
                                ->label('Domicilio Fiscal del Emisor')
                                ->formatStateUsing(fn ($state): string => (string) ($state ?: Setting::getFiscalIssuerData()['address']))
                                ->columnSpan(2)
                                ->disabled(),
                            TextInput::make('order.code')
                                ->label('Comanda Asociada')
                                ->default('N/A')
                                ->disabled(),
                        ]),
                    ]),

                Section::make('Datos Fiscales del Adquiriente / Receptor (Cliente)')
                    ->description('Identificación obligatoria del cliente receptor del documento fiscal')
                    ->schema([
                        Grid::make(4)->schema([
                            TextInput::make('customer_name')
                                ->label('Nombre Completo / Razón Social')
                                ->default('Consumidor Final')
                                ->columnSpan(2)
                                ->disabled(),
                            TextInput::make('customer_identification')
                                ->label('Cédula / RIF / Pasaporte')
                                ->default('V-00000000')
                                ->disabled(),
                            TextInput::make('customer_phone')
                                ->label('Teléfono del Cliente')
                                ->formatStateUsing(fn ($state, ?Invoice $record): string => (string) ($state ?: ($record !== null && $record->customer !== null ? ($record->customer->phone ?? 'N/A') : 'N/A')))
                                ->disabled(),
                        ]),
                        Grid::make(3)->schema([
                            TextInput::make('customer_address')
                                ->label('Domicilio Fiscal / Dirección del Cliente')
                                ->formatStateUsing(fn ($state, ?Invoice $record): string => (string) ($state ?: ($record !== null && $record->customer !== null ? ($record->customer->address ?? 'Caracas, Distrito Capital') : 'Caracas, Distrito Capital')))
                                ->columnSpan(2)
                                ->disabled(),
                            TextInput::make('order.diningTable.identifier')
                                ->label('Mesa / Ubicación')
                                ->default('Barra / Para Llevar')
                                ->disabled(),
                        ]),
                    ]),

                Section::make('Desglose Tributario Venezolano (LIVA / IGTF — Precios con IVA Incluido)')
                    ->description('Los precios de los productos ya incluyen IVA. Aquí se discrimina cuánto del total corresponde a IVA, bases imponibles sin IVA e IGTF (3%).')
                    ->schema([
                        Grid::make(4)->schema([
                            TextInput::make('exempt_amount')
                                ->label('Monto Exento / Exonerado (E 0%)')
                                ->prefix('Bs.')
                                ->disabled(),
                            TextInput::make('taxable_base')
                                ->label('Base Imponible (Sin IVA)')
                                ->prefix('Bs.')
                                ->disabled(),
                            TextInput::make('subtotal')
                                ->label('Subtotal (IVA Incluido)')
                                ->prefix('Bs.')
                                ->disabled(),
                            TextInput::make('tax')
                                ->label('Del Total corresponde a IVA')
                                ->prefix('Bs.')
                                ->helperText('IVA ya incluido en el total (no se suma adicionalmente)')
                                ->disabled(),
                        ]),
                        Grid::make(4)->schema([
                            TextInput::make('discount')
                                ->label('Descuento / Bonificación')
                                ->prefix('Bs.')
                                ->disabled(),
                            TextInput::make('tip')
                                ->label('Servicio / Propina')
                                ->prefix('Bs.')
                                ->disabled(),
                            TextInput::make('igtf_amount')
                                ->label('IGTF (3% Pagos en Divisas)')
                                ->prefix('Bs.')
                                ->disabled(),
                            TextInput::make('total')
                                ->label('Total Factura Fiscal')
                                ->prefix('Bs.')
                                ->disabled(),
                        ]),
                        Placeholder::make('tax_summary_breakdown')
                            ->label('Cuadro Resumen de Alícuotas e Impuestos (SENIAT)')
                            ->content(fn (?Invoice $record): HtmlString => self::renderTaxBreakdownTable(
                                fiscalData: $record?->fiscal_data,
                                subtotal: (float) ($record !== null ? $record->subtotal : 0),
                                tax: (float) ($record !== null ? $record->tax : 0),
                                total: (float) ($record !== null ? $record->total : 0),
                                igtfAmount: (float) ($record !== null ? $record->igtf_amount : 0),
                                exchangeRate: (float) ($record !== null && $record->exchange_rate !== null ? $record->exchange_rate : 45.5),
                            )),
                    ]),

                Section::make('Método de Cobro y Conciliación')
                    ->description('Transacción, pasarela de pago, divisas BCV y turno de caja')
                    ->schema([
                        Grid::make(4)->schema([
                            TextInput::make('payment_method')
                                ->label('Método de Pago')
                                ->formatStateUsing(fn ($state): string => match ($state) {
                                    Invoice::METHOD_CASH => '💵 Efectivo (Bolívares)',
                                    Invoice::METHOD_CASH_USD => '💵 Efectivo ($ USD)',
                                    Invoice::METHOD_CASH_EUR => '💶 Efectivo (€ EUR)',
                                    Invoice::METHOD_CARD => '💳 Tarjeta / Punto de Venta',
                                    Invoice::METHOD_PAGO_MOVIL => '📲 Pago Móvil',
                                    Invoice::METHOD_CASHEA => '🛍️ Cashea (Cuotas)',
                                    Invoice::METHOD_BINANCE_PAY => '🪙 Binance Pay (USDT)',
                                    Invoice::METHOD_TRANSFER => '🏦 Transferencia Bancaria',
                                    Invoice::METHOD_SPLIT => '🔀 Múltiples Métodos (Pago Mixto)',
                                    default => strtoupper((string) ($state ?? 'N/A')),
                                })
                                ->disabled(),
                            TextInput::make('currency')
                                ->label('Moneda de Pago')
                                ->default('VES')
                                ->disabled(),
                            TextInput::make('exchange_rate')
                                ->label('Tasa BCV Aplicada')
                                ->prefix('Bs./USD')
                                ->disabled(),
                            TextInput::make('operation_id')
                                ->label('N° Referencia / Folio')
                                ->default('N/A')
                                ->disabled(),
                        ]),
                        Grid::make(3)->schema([
                            TextInput::make('received_amount')
                                ->label('Monto Recibido')
                                ->prefix('Bs.')
                                ->disabled(),
                            TextInput::make('change_amount')
                                ->label('Vuelto / Cambio')
                                ->prefix('Bs.')
                                ->disabled(),
                            TextInput::make('cash_shift_id')
                                ->label('Turno de Caja')
                                ->formatStateUsing(fn (?Invoice $record): string => $record?->cash_shift_id
                                    ? "Turno #{$record->cash_shift_id}".($record->cashShift?->user ? " ({$record->cashShift->user->name})" : '')
                                    : 'Sin turno asignado')
                                ->disabled(),
                        ]),
                    ]),

                Section::make('Desglose de Pagos Mixtos')
                    ->description('Detalle de cada método y monto aplicado para liquidar esta factura')
                    ->visible(fn (?Invoice $record): bool => $record?->payment_method === Invoice::METHOD_SPLIT || ! empty($record?->payment_breakdown['payments']))
                    ->schema([
                        Placeholder::make('split_payments_table')
                            ->label('')
                            ->content(fn (?Invoice $record): HtmlString => self::renderSplitPaymentsTable($record)),
                    ]),

                Section::make('Detalle de Renglones Facturados (Platillos y Bebidas)')
                    ->description('Listado de ítems con indicador de alícuota fiscal venezolana: (G) General 16%, (R) Reducida 8%, (E) Exento 0%')
                    ->schema([
                        Placeholder::make('items_tax_summary_table')
                            ->label('')
                            ->content(fn (?Invoice $record): HtmlString => self::renderItemsTable($record)),
                    ]),
            ]);
    }

    /**
     * Render a Venezuelan SENIAT tax summary table for Invoice or Prebill.
     *
     * @param  array<string, mixed>|null  $fiscalData
     */
    public static function renderTaxBreakdownTable(
        ?array $fiscalData,
        float $subtotal,
        float $tax,
        float $total,
        float $igtfAmount = 0.0,
        float $exchangeRate = 45.5,
        bool $isPrebill = false
    ): HtmlString {
        $tb = $fiscalData['tax_breakdown'] ?? [];
        $exempt = number_format((float) ($tb['exempt_amount'] ?? ($tax <= 0 ? $subtotal : 0)), 2, ',', '.');
        $biGeneral = number_format((float) ($tb['taxable_base_general'] ?? ($tax > 0 ? max(0, $subtotal - $tax) : 0)), 2, ',', '.');
        $ivaGeneral = number_format((float) ($tb['tax_amount_general'] ?? $tax), 2, ',', '.');
        $biReduced = number_format((float) ($tb['taxable_base_reduced'] ?? 0), 2, ',', '.');
        $ivaReduced = number_format((float) ($tb['tax_amount_reduced'] ?? 0), 2, ',', '.');
        $subtotalSinIva = number_format((float) ($tb['subtotal_without_tax'] ?? max(0, $subtotal - $tax)), 2, ',', '.');
        $totalIvaFmt = number_format($tax, 2, ',', '.');
        $totalFmt = number_format($total, 2, ',', '.');
        $igtfBase = number_format((float) ($tb['igtf_base'] ?? ($isPrebill ? $total : 0)), 2, ',', '.');
        $igtfVal = number_format($igtfAmount > 0 ? $igtfAmount : (float) ($tb['igtf_amount'] ?? ($isPrebill ? round($total * 0.03, 2) : 0)), 2, ',', '.');

        $rates = $fiscalData['exchange_rates'] ?? [];
        $usdRate = (float) ($rates['USD'] ?? ($exchangeRate > 0 ? $exchangeRate : 45.5));
        $eurRate = (float) ($rates['EUR'] ?? 49.5);
        $totalUsd = number_format($usdRate > 0 ? round($total / $usdRate, 2) : 0, 2, ',', '.');
        $totalEur = number_format($eurRate > 0 ? round($total / $eurRate, 2) : 0, 2, ',', '.');
        $usdRateFmt = number_format($usdRate, 2, ',', '.');
        $eurRateFmt = number_format($eurRate, 2, ',', '.');
        $igtfLabel = $isPrebill ? 'IGTF Referencial (3% si paga en Divisas)' : 'IGTF Percibido (3% Pagos en Divisas)';

        $html = "
            <div class='overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700 shadow-xs'>
                <table class='min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-left text-xs'>
                    <thead class='bg-gray-50 dark:bg-gray-800 uppercase font-semibold text-gray-600 dark:text-gray-300'>
                        <tr>
                            <th class='py-2 px-3'>Concepto Tributario (SENIAT)</th>
                            <th class='py-2 px-3 text-center'>Alícuota</th>
                            <th class='py-2 px-3 text-right'>Base Imponible Sin IVA (Bs.)</th>
                            <th class='py-2 px-3 text-right'>IVA Incluido en el Total (Bs.)</th>
                        </tr>
                    </thead>
                    <tbody class='divide-y divide-gray-100 dark:divide-gray-800 bg-white dark:bg-gray-900'>
                        <tr>
                            <td class='py-2 px-3 font-medium text-gray-800 dark:text-gray-200'>Ventas Exentas o Exoneradas (E)</td>
                            <td class='py-2 px-3 text-center font-mono text-gray-600 dark:text-gray-400'>0%</td>
                            <td class='py-2 px-3 text-right font-mono text-gray-900 dark:text-gray-100'>Bs. {$exempt}</td>
                            <td class='py-2 px-3 text-right font-mono text-gray-500'>Bs. 0,00</td>
                        </tr>
                        <tr>
                            <td class='py-2 px-3 font-medium text-gray-800 dark:text-gray-200'>Alícuota General IVA (G)</td>
                            <td class='py-2 px-3 text-center font-mono text-gray-600 dark:text-gray-400'>16%</td>
                            <td class='py-2 px-3 text-right font-mono text-gray-900 dark:text-gray-100'>Bs. {$biGeneral}</td>
                            <td class='py-2 px-3 text-right font-mono font-semibold text-gray-900 dark:text-gray-100'>Bs. {$ivaGeneral}</td>
                        </tr>
                        <tr>
                            <td class='py-2 px-3 font-medium text-gray-800 dark:text-gray-200'>Alícuota Reducida IVA (R)</td>
                            <td class='py-2 px-3 text-center font-mono text-gray-600 dark:text-gray-400'>8%</td>
                            <td class='py-2 px-3 text-right font-mono text-gray-900 dark:text-gray-100'>Bs. {$biReduced}</td>
                            <td class='py-2 px-3 text-right font-mono text-gray-900 dark:text-gray-100'>Bs. {$ivaReduced}</td>
                        </tr>
                        <tr class='bg-emerald-50/40 dark:bg-emerald-950/20 font-semibold'>
                            <td colspan='2' class='py-2 px-3 text-emerald-900 dark:text-emerald-200'>Del Total (Bs. {$totalFmt}) corresponde a Base sin IVA / IVA Incluido:</td>
                            <td class='py-2 px-3 text-right font-mono text-emerald-900 dark:text-emerald-200'>Bs. {$subtotalSinIva}</td>
                            <td class='py-2 px-3 text-right font-mono text-emerald-900 dark:text-emerald-200'>Bs. {$totalIvaFmt}</td>
                        </tr>
                        <tr class='bg-amber-50/40 dark:bg-amber-950/20'>
                            <td class='py-2 px-3 font-medium text-amber-800 dark:text-amber-300'>{$igtfLabel}</td>
                            <td class='py-2 px-3 text-center font-mono text-amber-700 dark:text-amber-400'>3%</td>
                            <td class='py-2 px-3 text-right font-mono text-amber-900 dark:text-amber-200'>Bs. {$igtfBase}</td>
                            <td class='py-2 px-3 text-right font-mono font-semibold text-amber-900 dark:text-amber-200'>Bs. {$igtfVal}</td>
                        </tr>
                    </tbody>
                    <tfoot class='bg-gray-50 dark:bg-gray-800/70 text-xs font-semibold text-gray-700 dark:text-gray-300'>
                        <tr>
                            <td colspan='2' class='py-2 px-3'>Equivalencia Referencial BCV (USD: Bs. {$usdRateFmt} | EUR: Bs. {$eurRateFmt})</td>
                            <td class='py-2 px-3 text-right font-mono text-emerald-700 dark:text-emerald-400'>USD \${$totalUsd}</td>
                            <td class='py-2 px-3 text-right font-mono text-blue-700 dark:text-blue-400'>EUR €{$totalEur}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        ";

        return new HtmlString($html);
    }

    public static function renderItemsTable(?Invoice $record): HtmlString
    {
        if (! $record) {
            return new HtmlString('<p class="text-gray-500 italic text-sm">Sin datos de factura.</p>');
        }

        $items = $record->fiscal_data['items_tax_summary'] ?? null;

        if (empty($items) && $record->order) {
            $record->order->loadMissing('items.product');
            $items = $record->order->items->map(function ($item): array {
                $rate = (float) ($item->tax_rate ?? 16.0);
                $extracted = app(TaxCalculationService::class)->extractIncludedTax((float) $item->subtotal, $rate);

                return [
                    'sku' => $item->product !== null ? $item->product->sku : 'ITEM',
                    'quantity' => $item->quantity,
                    'name' => $item->product !== null ? $item->product->name : 'Producto',
                    'unit_price' => $item->unit_price,
                    'tax_rate' => $rate,
                    'tax_code' => Invoice::resolveTaxCode($rate),
                    'tax' => $item->tax ?? $extracted['tax'],
                    'subtotal' => $item->subtotal,
                ];
            })->toArray();
        }

        return self::renderItemsHtmlTable($items ?? []);
    }

    /**
     * Shared HTML table renderer for items in both Invoice and Prebill forms.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public static function renderItemsHtmlTable(array $items): HtmlString
    {
        if (empty($items)) {
            return new HtmlString('<p class="text-sm text-gray-500 italic py-2">No se registraron ítems desglosados en este documento.</p>');
        }

        $rows = '';
        foreach ($items as $item) {
            $qty = e((string) ($item['quantity'] ?? 1));
            $sku = e((string) ($item['sku'] ?? 'ITEM'));
            $name = e((string) ($item['name'] ?? 'Producto'));
            $unitPrice = number_format((float) ($item['unit_price'] ?? 0), 2, ',', '.');
            $rate = (float) ($item['tax_rate'] ?? 16);
            $taxCode = e((string) ($item['tax_code'] ?? Invoice::resolveTaxCode($rate)));
            $taxRate = number_format($rate, 0);
            $subVal = (float) ($item['subtotal'] ?? 0);
            $extracted = app(TaxCalculationService::class)->extractIncludedTax($subVal, $rate);
            $taxVal = isset($item['tax']) ? (float) $item['tax'] : $extracted['tax'];
            $taxFormatted = number_format($taxVal, 2, ',', '.');
            $subtotal = number_format($subVal, 2, ',', '.');

            $rows .= "
                <tr class='border-b border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800/50'>
                    <td class='py-2.5 px-3 text-sm font-semibold text-gray-900 dark:text-gray-100'>{$qty}x</td>
                    <td class='py-2.5 px-3 text-xs font-mono text-gray-500 dark:text-gray-400'>{$sku}</td>
                    <td class='py-2.5 px-3 text-sm text-gray-800 dark:text-gray-200 font-medium'>{$name}</td>
                    <td class='py-2.5 px-3 text-sm text-right font-mono text-gray-700 dark:text-gray-300'>Bs. {$unitPrice}</td>
                    <td class='py-2.5 px-3 text-xs text-center font-mono font-semibold text-gray-700 dark:text-gray-300'>({$taxCode}) {$taxRate}%</td>
                    <td class='py-2.5 px-3 text-sm text-right font-mono text-gray-600 dark:text-gray-400'>Bs. {$taxFormatted}</td>
                    <td class='py-2.5 px-3 text-sm text-right font-bold font-mono text-gray-900 dark:text-gray-100'>Bs. {$subtotal}</td>
                </tr>
            ";
        }

        $html = "
            <div class='overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700 shadow-xs'>
                <table class='min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-left'>
                    <thead class='bg-gray-50 dark:bg-gray-800 text-xs uppercase font-medium text-gray-600 dark:text-gray-300'>
                        <tr>
                            <th class='py-2.5 px-3'>Cant.</th>
                            <th class='py-2.5 px-3'>Código</th>
                            <th class='py-2.5 px-3'>Descripción del Platillo / Bebida</th>
                            <th class='py-2.5 px-3 text-right'>Precio Unit. (IVA Inc.)</th>
                            <th class='py-2.5 px-3 text-center'>Alícuota</th>
                            <th class='py-2.5 px-3 text-right'>IVA Incluido</th>
                            <th class='py-2.5 px-3 text-right'>Total Renglón (IVA Inc.)</th>
                        </tr>
                    </thead>
                    <tbody class='divide-y divide-gray-100 dark:divide-gray-800 bg-white dark:bg-gray-900'>
                        {$rows}
                    </tbody>
                </table>
            </div>
        ";

        return new HtmlString($html);
    }

    public static function renderSplitPaymentsTable(?Invoice $record): HtmlString
    {
        if (! $record) {
            return new HtmlString('');
        }

        $payments = $record->payment_breakdown['payments'] ?? [];

        if (empty($payments)) {
            return new HtmlString('<p class="text-sm text-gray-500 italic py-2">No hay desglose de pagos múltiples registrado.</p>');
        }

        $rows = '';
        foreach ($payments as $p) {
            $methodLabel = match ($p['method'] ?? '') {
                'cash' => '💵 Efectivo (Bolívares)',
                'cash_usd' => '💵 Efectivo ($ USD)',
                'cash_eur' => '💶 Efectivo (€ EUR)',
                'card' => '💳 Tarjeta / Punto de Venta',
                'pago_movil' => '📲 Pago Móvil',
                'cashea' => '🛍️ Cashea',
                'binance_pay' => '🪙 Binance Pay',
                'transfer' => '🏦 Transferencia Bancaria',
                default => strtoupper((string) ($p['method'] ?? 'N/A')),
            };
            $method = e($methodLabel);
            $amount = number_format((float) ($p['amount'] ?? 0), 2, ',', '.');
            $ref = e((string) ($p['reference'] ?? ($p['operation_id'] ?? '-')));
            $change = isset($p['change']) && (float) $p['change'] > 0
                ? 'Bs. '.number_format((float) $p['change'], 2, ',', '.')
                : '-';

            $rows .= "
                <tr class='border-b border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800/50'>
                    <td class='py-2.5 px-3 text-sm font-semibold text-gray-900 dark:text-gray-100'>{$method}</td>
                    <td class='py-2.5 px-3 text-sm text-right font-bold font-mono text-gray-900 dark:text-gray-100'>Bs. {$amount}</td>
                    <td class='py-2.5 px-3 text-sm font-mono text-center text-gray-700 dark:text-gray-300'>{$ref}</td>
                    <td class='py-2.5 px-3 text-sm text-right font-mono text-gray-500 dark:text-gray-400'>{$change}</td>
                </tr>
            ";
        }

        $html = "
            <div class='overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700 shadow-xs'>
                <table class='min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-left'>
                    <thead class='bg-gray-50 dark:bg-gray-800 text-xs uppercase font-medium text-gray-600 dark:text-gray-300'>
                        <tr>
                            <th class='py-2.5 px-3'>Método de Pago</th>
                            <th class='py-2.5 px-3 text-right'>Monto Liquidado (Bs.)</th>
                            <th class='py-2.5 px-3 text-center'>Referencia / Folio</th>
                            <th class='py-2.5 px-3 text-right'>Vuelto</th>
                        </tr>
                    </thead>
                    <tbody class='divide-y divide-gray-100 dark:divide-gray-800 bg-white dark:bg-gray-900'>
                        {$rows}
                    </tbody>
                </table>
            </div>
        ";

        return new HtmlString($html);
    }
}
