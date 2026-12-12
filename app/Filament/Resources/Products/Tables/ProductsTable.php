<?php

namespace App\Filament\Resources\Products\Tables;

use App\Models\Product;
use App\Services\Inventory\RecipeCostCalculator;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['category', 'recipes.ingredient']))
            ->columns([
                TextColumn::make('category.name')
                    ->label('Categoría')
                    ->searchable(),
                TextColumn::make('name')
                    ->label('Platillo / Producto')
                    ->searchable(),
                TextColumn::make('sku')
                    ->label('SKU')
                    ->searchable(),
                TextColumn::make('price')
                    ->label('Precio Venta')
                    ->state(fn (Product $record) => number_format($record->price, 2).' '.($record->currency ?? 'VES'))
                    ->description(fn (Product $record) => 'Bs. '.number_format($record->getPriceVes(), 2).' | $'.number_format($record->getPriceUsd(), 2).' | €'.number_format($record->getPriceEur(), 2))
                    ->sortable(),
                TextColumn::make('tax_rate')
                    ->label('IVA')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 1).'%')
                    ->badge()
                    ->color(fn ($state) => (float) $state === 0.0 ? 'gray' : ((float) $state <= 8.0 ? 'info' : 'warning'))
                    ->sortable(),
                TextColumn::make('calculated_cost')
                    ->label('Costo Unitario (CPP)')
                    ->state(fn (Product $record) => app(RecipeCostCalculator::class)->calculateUnitCost($record))
                    ->money('VES'),
                TextColumn::make('gross_profit')
                    ->label('Ganancia Bruta')
                    ->state(fn (Product $record) => app(RecipeCostCalculator::class)->calculateGrossProfit($record))
                    ->money('VES'),
                TextColumn::make('gross_margin')
                    ->label('Margen %')
                    ->state(fn (Product $record) => app(RecipeCostCalculator::class)->calculateGrossMarginPercentage($record).'%')
                    ->badge()
                    ->color(fn (Product $record) => match (app(RecipeCostCalculator::class)->getMarginColor($record)) {
                        'success' => 'success',
                        'warning' => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('inventory_type')
                    ->label('Tipo de Inventario')
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'compound_product' => 'Receta / Compuesto',
                        'simple_product' => 'Producto Directo',
                        'raw_material' => 'Insumo / Materia Prima',
                        default => $state,
                    })
                    ->badge(),
                TextColumn::make('recipes_count')
                    ->label('Ingredientes')
                    ->counts('recipes')
                    ->badge()
                    ->color('info')
                    ->formatStateUsing(fn ($state, Product $record) => $record->inventory_type === Product::TYPE_COMPOUND ? "{$state} insumos" : '-')
                    ->toggleable(),
                TextColumn::make('station')
                    ->label('Estación')
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'kitchen' => 'Cocina',
                        'bar' => 'Barra / Bebidas',
                        default => $state,
                    })
                    ->badge(),
                TextColumn::make('unit_of_measure')
                    ->label('Unidad')
                    ->badge()
                    ->sortable(),
                TextColumn::make('current_stock')
                    ->label('Stock Actual')
                    ->state(fn (Product $record) => $record->getCurrentStock())
                    ->numeric(2)
                    ->sortable(),
                TextColumn::make('minimum_stock')
                    ->label('Stock Mínimo')
                    ->numeric(2)
                    ->toggleable(isToggledHiddenByDefault: true),
                ImageColumn::make('image_url')
                    ->label('Imagen'),
                IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean(),
                IconColumn::make('allow_notes')
                    ->label('Notas de Cocina')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Creado el')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Actualizado el')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('inventory_type')
                    ->label('Tipo de Ítem')
                    ->options([
                        'compound_product' => 'Receta / Compuesto',
                        'simple_product' => 'Producto Directo',
                        'raw_material' => 'Insumo / Materia Prima',
                    ]),
                SelectFilter::make('station')
                    ->label('Estación')
                    ->options([
                        'kitchen' => 'Cocina',
                        'bar' => 'Barra / Bebidas',
                    ]),
            ])
            ->recordActions([
                Action::make('update_stock')
                    ->label('Actualizar Existencia')
                    ->icon('heroicon-o-cube')
                    ->color('info')
                    ->visible(fn (Product $record): bool => $record->isDirectStockManaged() && (bool) auth()->user()?->can('inventory.adjust-stock'))
                    ->authorize(fn (Product $record): bool => $record->isDirectStockManaged() && (bool) auth()->user()?->can('inventory.adjust-stock'))
                    ->fillForm(fn (Product $record): array => [
                        'current_stock' => $record->current_stock,
                    ])
                    ->schema([
                        TextInput::make('current_stock')
                            ->label('Nueva Existencia Total')
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->suffix(fn (Product $record): string => $record->getUnitOfMeasure()),
                    ])
                    ->action(function (Product $record, array $data): void {
                        abort_unless((bool) auth()->user()?->can('inventory.adjust-stock'), 403);
                        $record->update([
                            'current_stock' => (float) $data['current_stock'],
                        ]);
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
