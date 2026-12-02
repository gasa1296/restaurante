<?php

namespace App\Filament\Resources\Orders\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class OrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label('Código de Comanda')
                    ->disabled()
                    ->dehydrated(false),
                Select::make('dining_table_id')
                    ->label('Mesa')
                    ->relationship('diningTable', 'identifier')
                    ->searchable()
                    ->nullable(),
                Select::make('user_id')
                    ->label('Mesonero / Responsable')
                    ->relationship('user', 'name')
                    ->required()
                    ->searchable(),
                Select::make('customer_id')
                    ->label('Cliente')
                    ->relationship('customer', 'name')
                    ->searchable()
                    ->nullable(),
                Select::make('type')
                    ->label('Tipo de Servicio')
                    ->options([
                        'dine_in' => '🍽️ Consumo en Mesa',
                        'takeaway' => '🥡 Para Llevar',
                        'delivery' => '🛵 Entrega a Domicilio',
                    ])
                    ->required(),
                Select::make('status')
                    ->label('Estado de Comanda')
                    ->options([
                        'active' => 'Abierta / En Curso',
                        'billed' => 'Precuenta Emitida',
                        'paid' => 'Cobrada / Pagada',
                        'cancelled' => 'Cancelada',
                    ])
                    ->required(),
                TextInput::make('diners_count')
                    ->label('Número de Comensales')
                    ->numeric()
                    ->default(1)
                    ->required(),
                TextInput::make('total')
                    ->label('Monto Total')
                    ->numeric()
                    ->prefix('Bs.')
                    ->disabled()
                    ->dehydrated(false),
                DateTimePicker::make('opened_at')
                    ->label('Fecha y Hora de Apertura')
                    ->disabled()
                    ->dehydrated(false),
                DateTimePicker::make('closed_at')
                    ->label('Fecha y Hora de Cierre')
                    ->nullable(),
                Textarea::make('notes')
                    ->label('Observaciones / Notas de Comanda')
                    ->rows(3)
                    ->columnSpanFull(),
            ]);
    }
}
