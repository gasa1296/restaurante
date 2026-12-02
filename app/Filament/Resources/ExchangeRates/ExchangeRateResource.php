<?php

namespace App\Filament\Resources\ExchangeRates;

use App\Filament\Resources\ExchangeRates\Pages\ListExchangeRates;
use App\Models\ExchangeRate;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ExchangeRateResource extends Resource
{
    protected static ?string $model = ExchangeRate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static string|UnitEnum|null $navigationGroup = 'Ajustes & Configuración';

    protected static ?string $modelLabel = 'Tasa de Cambio';

    protected static ?string $pluralModelLabel = 'Tasas de Cambio';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('currency')
                    ->label('Moneda Extranjera')
                    ->badge()
                    ->sortable()
                    ->searchable(),
                TextColumn::make('rate')
                    ->label('Tasa en Bolívares (VES)')
                    ->numeric(4)
                    ->sortable(),
                TextColumn::make('source')
                    ->label('Fuente / Origen')
                    ->badge()
                    ->color('info')
                    ->searchable(),
                TextColumn::make('fetched_at')
                    ->label('Fecha de Consulta')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Registrado el')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('fetched_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExchangeRates::route('/'),
        ];
    }
}
