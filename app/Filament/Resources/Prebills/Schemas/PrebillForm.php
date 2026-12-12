<?php

namespace App\Filament\Resources\Prebills\Schemas;

use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Models\Invoice;
use App\Models\Prebill;
use App\Models\Setting;
use App\Services\Billing\TaxCalculationService;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class PrebillForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identificación de Precuenta (Documento No Fiscal) y Datos del Emisor')
                    ->description('Estructura homologada con la factura fiscal venezolana — Este documento no tiene validez fiscal')
                    ->schema([
                        Grid::make(4)->schema([
                            TextInput::make('code')
                                ->label('N° de Precuenta')
                                ->disabled(),
                            TextInput::make('order.code')
                                ->label('Comanda Asociada')
                                ->default('N/A')
                                ->disabled(),
                            TextInput::make('user.name')
                                ->label('Atendido / Emitido Por')
                                ->default('Caja')
                                ->disabled(),
                            DateTimePicker::make('created_at')
                                ->label('Fecha y Hora de Emisión')
                                ->disabled(),
                        ]),
                        Grid::make(3)->schema([
                            TextInput::make('issuer_business_name')
                                ->label('Razón Social del Emisor')
                                ->formatStateUsing(fn ($state): string => (string) ($state ?: Setting::getFiscalIssuerData()['business_name']))
                                ->columnSpan(2)
                                ->disabled(),
                            TextInput::make('issuer_rif')
                                ->label('RIF del Emisor')
                                ->formatStateUsing(fn ($state): string => (string) ($state ?: Setting::getFiscalIssuerData()['rif']))
                                ->disabled(),
                        ]),
                        Grid::make(3)->schema([
                            TextInput::make('issuer_address')
                                ->label('Domicilio Fiscal del Emisor')
                                ->formatStateUsing(fn ($state): string => (string) ($state ?: Setting::getFiscalIssuerData()['address']))
                                ->columnSpan(2)
                                ->disabled(),
                            TextInput::make('items_count')
                                ->label('Cantidad Total de Ítems')
                                ->disabled(),
                        ]),
                    ]),

                Section::make('Datos Fiscales del Cliente Receptor')
                    ->description('Datos del comensal o contribuyente asignado a la mesa/comanda')
                    ->schema([
                        Grid::make(4)->schema([
                            TextInput::make('customer_name')
                                ->label('Nombre Completo / Razón Social')
                                ->formatStateUsing(fn ($state, ?Prebill $record): string => (string) ($state ?: ($record?->customer?->name ?: ($record?->order?->customer?->name ?: 'Consumidor Final'))))
                                ->columnSpan(2)
                                ->disabled(),
                            TextInput::make('customer_identification')
                                ->label('Cédula / RIF / Pasaporte')
                                ->formatStateUsing(fn ($state, ?Prebill $record): string => (string) ($state ?: ($record?->customer?->identification_number ?: ($record?->order?->customer?->identification_number ?: 'V-00000000'))))
                                ->disabled(),
                            TextInput::make('customer_phone')
                                ->label('Teléfono del Cliente')
                                ->formatStateUsing(fn ($state, ?Prebill $record): string => (string) ($state ?: ($record?->customer?->phone ?: ($record?->order?->customer?->phone ?: 'N/A'))))
                                ->disabled(),
                        ]),
                        Grid::make(3)->schema([
                            TextInput::make('customer_address')
                                ->label('Domicilio Fiscal / Dirección del Cliente')
                                ->formatStateUsing(fn ($state, ?Prebill $record): string => (string) ($state ?: ($record?->customer?->address ?: ($record?->order?->customer?->address ?: 'Caracas, Distrito Capital'))))
                                ->columnSpan(2)
                                ->disabled(),
                            TextInput::make('order.diningTable.identifier')
                                ->label('Mesa / Ubicación')
                                ->default('Barra / Para Llevar')
                                ->disabled(),
                        ]),
                    ]),

                Section::make('Desglose Tributario Venezolano (LIVA / IGTF — Precios con IVA Incluido)')
                    ->description('Los precios de los productos ya incluyen IVA. Aquí se discrimina cuánto del total corresponde a IVA, bases imponibles sin IVA e IGTF referencial (3%).')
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
                                ->label('IGTF Ref. (3% si paga en Divisas)')
                                ->prefix('Bs.')
                                ->disabled(),
                            TextInput::make('total')
                                ->label('Monto Total a Pagar')
                                ->prefix('Bs.')
                                ->disabled(),
                        ]),
                        Placeholder::make('prebill_tax_summary_breakdown')
                            ->label('Cuadro Resumen de Alícuotas e Impuestos (Estructura Homologada SENIAT)')
                            ->content(fn (?Prebill $record): HtmlString => InvoiceForm::renderTaxBreakdownTable(
                                fiscalData: $record?->fiscal_data,
                                subtotal: (float) ($record !== null ? $record->subtotal : 0),
                                tax: (float) ($record !== null ? $record->tax : 0),
                                total: (float) ($record !== null ? $record->total : 0),
                                igtfAmount: (float) ($record !== null ? $record->igtf_amount : 0),
                                exchangeRate: (float) ($record !== null && $record->exchange_rate !== null ? $record->exchange_rate : 45.5),
                                isPrebill: true
                            )),
                    ]),

                Section::make('Detalle de Renglones en la Precuenta (Platillos y Bebidas)')
                    ->description('Listado de ítems consumidos con indicador de alícuota fiscal: (G) General 16%, (R) Reducida 8%, (E) Exento 0%')
                    ->schema([
                        Placeholder::make('prebill_items_table')
                            ->label('')
                            ->content(fn (?Prebill $record): HtmlString => self::renderItemsTable($record)),
                    ]),
            ]);
    }

    public static function renderItemsTable(?Prebill $record): HtmlString
    {
        if (! $record) {
            return new HtmlString('<p class="text-gray-500 italic text-sm">Sin datos de precuenta.</p>');
        }

        $items = $record->snapshot ?? ($record->fiscal_data['items_tax_summary'] ?? null);

        if (empty($items) && $record->order !== null) {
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

        return InvoiceForm::renderItemsHtmlTable($items ?? []);
    }
}
