<?php

namespace App\Filament\Resources\DiningTables\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class DiningTableForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('area_id')
                    ->relationship('area', 'name')
                    ->required(),
                TextInput::make('identifier')
                    ->required(),
                TextInput::make('capacity')
                    ->required()
                    ->numeric()
                    ->default(4),
                Select::make('status')
                    ->options([
                        'available' => 'Disponible',
                        'occupied' => 'Ocupada',
                        'billed' => 'Precuenta emitida',
                        'dirty' => 'Sucia / En limpieza',
                        'reserved' => 'Reservada',
                    ])
                    ->required()
                    ->default('available'),
                TextInput::make('position_x')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('position_y')
                    ->required()
                    ->numeric()
                    ->default(0),
            ]);
    }
}
