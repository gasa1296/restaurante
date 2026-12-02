<?php

namespace App\Filament\Resources\Orders\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('N° Comanda')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('diningTable.identifier')
                    ->label('Mesa')
                    ->default('Sin mesa')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('user.name')
                    ->label('Mesonero / Responsable')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('customer.name')
                    ->label('Cliente')
                    ->default('Consumidor Final')
                    ->searchable(),
                TextColumn::make('type')
                    ->label('Tipo de Servicio')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'dine_in' => '🍽️ Mesa',
                        'takeaway' => '🥡 Para Llevar',
                        'delivery' => '🛵 Delivery',
                        default => $state,
                    })
                    ->badge(),
                TextColumn::make('status')
                    ->label('Estado')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => 'Abierta / En Curso',
                        'billed' => 'Precuenta Emitida',
                        'paid' => 'Cobrada / Cerrada',
                        'cancelled' => 'Cancelada',
                        default => $state,
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'warning',
                        'billed' => 'info',
                        'paid' => 'success',
                        'cancelled' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('items_count')
                    ->label('Ítems')
                    ->counts('items')
                    ->sortable(),
                TextColumn::make('prebills_count')
                    ->label('Precuentas')
                    ->counts('prebills')
                    ->badge()
                    ->color(fn ($state) => $state > 0 ? 'info' : 'gray'),
                TextColumn::make('total')
                    ->label('Total')
                    ->money('VES')
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('opened_at')
                    ->label('Apertura')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('closed_at')
                    ->label('Cierre')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('opened_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Estado')
                    ->options([
                        'active' => 'Abiertas / En Curso',
                        'paid' => 'Cobradas / Cerradas',
                        'cancelled' => 'Canceladas',
                    ]),
                SelectFilter::make('type')
                    ->label('Tipo de Servicio')
                    ->options([
                        'dine_in' => 'Mesa',
                        'takeaway' => 'Para Llevar',
                        'delivery' => 'Delivery',
                    ]),
                SelectFilter::make('dining_table_id')
                    ->label('Mesa')
                    ->relationship('diningTable', 'identifier'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
