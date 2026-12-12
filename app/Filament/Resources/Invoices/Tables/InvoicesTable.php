<?php

namespace App\Filament\Resources\Invoices\Tables;

use App\Models\Invoice;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class InvoicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['order.diningTable', 'customer']))
            ->columns([
                TextColumn::make('invoice_number')
                    ->label('N° Factura')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('control_number')
                    ->label('N° Control SENIAT')
                    ->searchable()
                    ->sortable()
                    ->default(fn (Invoice $record): string => $record->control_number ?: ('00-'.str_pad((string) $record->id, 8, '0', STR_PAD_LEFT))),
                TextColumn::make('order.code')
                    ->label('Comanda')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('order.diningTable.identifier')
                    ->label('Mesa')
                    ->default('Barra / Llevar')
                    ->sortable(),
                TextColumn::make('customer_name')
                    ->label('Razón Social / Cliente')
                    ->searchable()
                    ->default(fn (Invoice $record): string => $record->customer !== null ? $record->customer->name : 'Consumidor Final'),
                TextColumn::make('customer_identification')
                    ->label('RIF / Cédula')
                    ->searchable()
                    ->default(fn (Invoice $record): string => ($record->customer !== null && ! empty($record->customer->identification_number)) ? $record->customer->identification_number : 'V-00000000'),
                TextColumn::make('payment_method')
                    ->label('Método de Pago')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        Invoice::METHOD_CASH => '💵 Efectivo (Bs.)',
                        Invoice::METHOD_CASH_USD => '💵 Efectivo ($ USD)',
                        Invoice::METHOD_CASH_EUR => '💶 Efectivo (€ EUR)',
                        Invoice::METHOD_CARD => '💳 Tarjeta / POS',
                        Invoice::METHOD_PAGO_MOVIL => '📲 Pago Móvil',
                        Invoice::METHOD_CASHEA => '🛍️ Cashea',
                        Invoice::METHOD_BINANCE_PAY => '🪙 Binance Pay',
                        Invoice::METHOD_TRANSFER => '🏦 Transferencia',
                        Invoice::METHOD_SPLIT => '🔀 Pago Mixto',
                        default => strtoupper($state),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        Invoice::METHOD_CASH, Invoice::METHOD_CASH_USD, Invoice::METHOD_CASH_EUR => 'success',
                        Invoice::METHOD_PAGO_MOVIL, Invoice::METHOD_CARD => 'info',
                        Invoice::METHOD_SPLIT => 'warning',
                        Invoice::METHOD_CASHEA, Invoice::METHOD_BINANCE_PAY => 'primary',
                        default => 'gray',
                    }),
                TextColumn::make('exempt_amount')
                    ->label('Exento (E)')
                    ->money('VES')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('taxable_base')
                    ->label('Base Imponible')
                    ->money('VES')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('subtotal')
                    ->label('Subtotal')
                    ->money('VES')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('tax')
                    ->label('IVA')
                    ->money('VES')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('igtf_amount')
                    ->label('IGTF (3%)')
                    ->money('VES')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('tip')
                    ->label('Propina / Servicio')
                    ->money('VES')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('total')
                    ->label('Total Facturado')
                    ->money('VES')
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('created_at')
                    ->label('Fecha y Hora')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('payment_method')
                    ->label('Método de Pago')
                    ->options([
                        Invoice::METHOD_CASH => 'Efectivo Bolívares (VES)',
                        Invoice::METHOD_CASH_USD => 'Efectivo Dólares (USD)',
                        Invoice::METHOD_CASH_EUR => 'Efectivo Euros (EUR)',
                        Invoice::METHOD_PAGO_MOVIL => 'Pago Móvil',
                        Invoice::METHOD_CARD => 'Tarjeta / Punto de Venta',
                        Invoice::METHOD_CASHEA => 'Cashea',
                        Invoice::METHOD_BINANCE_PAY => 'Binance Pay',
                        Invoice::METHOD_TRANSFER => 'Transferencia Bancaria',
                        Invoice::METHOD_SPLIT => 'Múltiples Métodos (Pago Mixto)',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('print_pdf')
                    ->label('Imprimir PDF')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (Invoice $record): string => route('pos.invoices.print', ['invoice' => $record->id, 'format' => 'pdf']))
                    ->openUrlInNewTab(),
            ])
            ->toolbarActions([]);
    }
}
