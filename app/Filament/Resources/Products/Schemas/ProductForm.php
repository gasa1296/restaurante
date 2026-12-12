<?php

namespace App\Filament\Resources\Products\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('category_id')
                    ->label('Categoría')
                    ->relationship('category', 'name'),
                TextInput::make('name')
                    ->label('Nombre del Producto')
                    ->required(),
                TextInput::make('sku')
                    ->label('Código / SKU')
                    ->required(),
                TextInput::make('price')
                    ->label('Precio de Venta Base (IVA Incluido)')
                    ->required()
                    ->numeric()
                    ->default(0)
                    ->helperText('Precio final de venta (con IVA ya incluido) fijado en la moneda de venta seleccionada.'),
                Select::make('currency')
                    ->label('Moneda de Venta')
                    ->options([
                        'VES' => 'Bolívares (VES)',
                        'USD' => 'Dólares ($ USD)',
                        'EUR' => 'Euros (€ EUR)',
                    ])
                    ->default('VES')
                    ->required()
                    ->helperText('Moneda base del precio. En el POS el cajero siempre verá el precio en las 3 monedas (VES, USD, EUR).'),
                TextInput::make('promotional_price')
                    ->label('Precio Promocional (Rebaja)')
                    ->numeric()
                    ->nullable()
                    ->helperText('Precio especial temporal aplicado durante la vigencia de la promoción en la moneda seleccionada.'),
                DateTimePicker::make('promo_starts_at')
                    ->label('Inicio de Promoción')
                    ->nullable(),
                DateTimePicker::make('promo_ends_at')
                    ->label('Fin de Promoción')
                    ->nullable(),
                TextInput::make('cost')
                    ->label('Costo Unitario')
                    ->required()
                    ->numeric()
                    ->default(0)
                    ->prefix('Bs.'),
                TextInput::make('tax_rate')
                    ->label('IVA a Pagar (%)')
                    ->numeric()
                    ->default(16.0)
                    ->suffix('%')
                    ->minValue(0)
                    ->maxValue(100)
                    ->required()
                    ->helperText('Alícuota de IVA a pagar por este producto (ej: 16% general, 8% reducido, 0% exento). Se aplica a la factura y a la precuenta.'),
                Select::make('inventory_type')
                    ->label('Tipo de Inventario')
                    ->options([
                        'simple_product' => 'Producto directo (con stock propio)',
                        'compound_product' => 'Producto compuesto / Receta / Combo (depende de insumos o sub-recetas)',
                        'raw_material' => 'Materia prima / Insumo base',
                    ])
                    ->required()
                    ->default('compound_product')
                    ->helperText('Un producto compuesto puede conformarse de múltiples productos: sub-recetas compuestas, productos simples o materias primas. Su receta y lista de materiales se configuran al editar.'),
                Select::make('station')
                    ->label('Estación de Preparación (KDS)')
                    ->options([
                        'kitchen' => 'Cocina Caliente',
                        'bar' => 'Barra / Bebidas',
                    ])
                    ->required()
                    ->default('kitchen'),
                TimePicker::make('available_from')
                    ->label('Disponible Desde')
                    ->nullable()
                    ->helperText('Restringe la venta en el POS antes de este horario (ej. 07:00).'),
                TimePicker::make('available_to')
                    ->label('Disponible Hasta')
                    ->nullable()
                    ->helperText('Restringe la venta en el POS después de este horario (ej. 11:00).'),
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
                    ->helperText('Unidad para control de existencias y recetas (gr, ml, unidad, kg, l, pza, porción).'),
                TextInput::make('minimum_stock')
                    ->label('Stock Mínimo (Alerta de Reposición)')
                    ->numeric()
                    ->default(0)
                    ->helperText('Nivel de existencias mínimo para generar alertas de compra.'),
                TextInput::make('current_stock')
                    ->label('Stock Actual')
                    ->required()
                    ->numeric()
                    ->default(0)
                    ->disabled(fn (): bool => ! auth()->user()?->can('inventory.adjust-stock'))
                    ->dehydrated(fn (): bool => (bool) auth()->user()?->can('inventory.adjust-stock'))
                    ->helperText('Solo usuarios con permiso de ajuste de inventario (Administrador y Encargado) pueden actualizar la existencia.'),
                FileUpload::make('image_url')
                    ->label('Foto del Platillo')
                    ->image()
                    ->disk('public')
                    ->directory('products')
                    ->maxSize(2048)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp']),
                Toggle::make('is_active')
                    ->label('Producto Activo en Menú')
                    ->default(true)
                    ->required(),
                Toggle::make('allow_notes')
                    ->label('Permite Modificadores / Notas de Cocina')
                    ->default(true)
                    ->required(),
            ]);
    }
}
