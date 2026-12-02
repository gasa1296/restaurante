<?php

namespace App\Filament\Resources\RawMaterials\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class RawMaterialForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('code')
                    ->required(),
                Select::make('unit_of_measure')
                    ->label('Unidad de Medida')
                    ->options([
                        'unidad' => 'Unidad (unidad)',
                        'gr' => 'Gramos (gr)',
                        'ml' => 'Mililitros (ml)',
                        'kg' => 'Kilogramos (kg)',
                        'l' => 'Litros (l)',
                        'pza' => 'Pieza (pza)',
                        'porción' => 'Porción',
                    ])
                    ->default('unidad')
                    ->searchable()
                    ->required()
                    ->helperText('Unidad para control de existencias y recetas (gr, ml, unidad, kg, l).'),
                TextInput::make('current_stock')
                    ->label('Stock Actual')
                    ->required()
                    ->numeric()
                    ->default(0)
                    ->disabled(fn (): bool => ! auth()->user()?->hasRole(['admin', 'manager']))
                    ->dehydrated(fn (): bool => (bool) auth()->user()?->hasRole(['admin', 'manager']))
                    ->helperText('Solo el Administrador y el Encargado pueden actualizar la existencia de cada insumo.'),
                TextInput::make('minimum_stock')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('average_cost')
                    ->required()
                    ->numeric()
                    ->default(0)
                    ->prefix('$'),
                Toggle::make('is_active')
                    ->required(),
            ]);
    }
}
