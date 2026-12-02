<?php

namespace App\Filament\Resources\Customers\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre o Razón Social')
                    ->required()
                    ->maxLength(255)
                    ->placeholder('Ej: Inversiones Los Andes, C.A. / Carlos Mendoza'),
                TextInput::make('identification_number')
                    ->label('Cédula / RIF / Pasaporte')
                    ->required()
                    ->maxLength(50)
                    ->unique(ignoreRecord: true)
                    ->placeholder('Ej: V-12345678 / J-12345678-0')
                    ->helperText('Identificador fiscal obligatorio para emitir facturas y precuentas.'),
                TextInput::make('phone')
                    ->label('Teléfono / Móvil')
                    ->tel()
                    ->nullable()
                    ->maxLength(30)
                    ->placeholder('Ej: +58 412 1234567'),
                TextInput::make('email')
                    ->label('Correo Electrónico')
                    ->email()
                    ->nullable()
                    ->maxLength(255)
                    ->placeholder('Ej: cliente@correo.com'),
                Textarea::make('address')
                    ->label('Dirección Fiscal o de Entrega')
                    ->nullable()
                    ->rows(3)
                    ->columnSpanFull()
                    ->placeholder('Ej: Av. Bolívar, Centro Comercial Las Américas, Local 12'),
            ]);
    }
}
