<?php

namespace App\Filament\Resources\Prebills\Tables;

use App\Models\Prebill;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PrebillsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['order.diningTable', 'order.customer', 'customer', 'user']))
            ->columns([
                TextColumn::make('code')
                    ->label('N° Precuenta')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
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
                    ->default(fn (Prebill $record): string => $record->customer !== null ? $record->customer->name : ($record->order !== null && $record->order->customer !== null ? $record->order->customer->name : 'Consumidor Final')),
                TextColumn::make('customer_identification')
                    ->label('RIF / Cédula')
                    ->searchable()
                    ->default(fn (Prebill $record): string => ($record->customer !== null && ! empty($record->customer->identification_number)) ? $record->customer->identification_number : (($record->order !== null && $record->order->customer !== null && ! empty($record->order->customer->identification_number)) ? $record->order->customer->identification_number : 'V-00000000')),
                TextColumn::make('user.name')
                    ->label('Emitido Por')
                    ->default('Sistema')
                    ->searchable(),
                TextColumn::make('items_count')
                    ->label('Ítems')
                    ->numeric()
                    ->sortable(),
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
                    ->label('IGTF Ref. (3%)')
                    ->money('VES')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('total')
                    ->label('Total Precuenta')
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
                SelectFilter::make('user_id')
                    ->label('Usuario Emisor')
                    ->relationship('user', 'name'),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('print_pdf')
                    ->label('Imprimir PDF')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (Prebill $record): string => route('pos.prebills.print', ['prebill' => $record->id, 'format' => 'pdf']))
                    ->openUrlInNewTab(),
            ])
            ->toolbarActions([]);
    }
}
