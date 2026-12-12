<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Models\Product;
use App\Models\Recipe;
use App\Services\Inventory\RecipeCostCalculator;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class RecipesRelationManager extends RelationManager
{
    protected static string $relationship = 'recipes';

    protected static ?string $title = 'Receta / Lista de Materiales (BOM)';

    protected static ?string $modelLabel = 'Ingrediente';

    protected static ?string $pluralModelLabel = 'Ingredientes de la Receta';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Product && $ownerRecord->inventory_type === Product::TYPE_COMPOUND;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('ingredient_id')
                    ->label('Ingrediente / Producto Base')
                    ->required()
                    ->searchable()
                    ->options(function (RelationManager $livewire, ?Recipe $record) {
                        /** @var Product $owner */
                        $owner = $livewire->getOwnerRecord();

                        return Product::query()
                            ->with('recipes.ingredient')
                            ->where('id', '!=', $owner->id)
                            ->where('is_active', true)
                            ->orderBy('name')
                            ->get()
                            ->filter(fn (Product $p): bool => ! $owner->wouldCreateRecipeCycle($p->id))
                            ->mapWithKeys(function (Product $p): array {
                                $typeLabel = match ($p->inventory_type) {
                                    Product::TYPE_COMPOUND => 'Compuesto / Sub-receta',
                                    Product::TYPE_SIMPLE => 'Producto Directo',
                                    Product::TYPE_RAW_MATERIAL => 'Materia Prima / Insumo',
                                    default => $p->inventory_type,
                                };
                                $uom = $p->getUnitOfMeasure();
                                $cost = number_format(app(RecipeCostCalculator::class)->calculateUnitCost($p), 2);

                                return [$p->id => "[{$typeLabel}] {$p->name} ({$p->sku}) - Costo: Bs. {$cost} / {$uom}"];
                            });
                    })
                    ->helperText('Selecciona un ingrediente: puede ser una sub-receta (producto compuesto), un producto simple o una materia prima.'),
                TextInput::make('quantity')
                    ->label('Cantidad Requerida')
                    ->required()
                    ->numeric()
                    ->default(1.0)
                    ->minValue(0.0001)
                    ->helperText('Cantidad necesaria para elaborar una unidad del producto.'),
                TextInput::make('yield_factor')
                    ->label('Factor de Rendimiento (Yield)')
                    ->required()
                    ->numeric()
                    ->default(1.0)
                    ->minValue(0.01)
                    ->maxValue(1.0)
                    ->helperText('1.0 = 100% de aprovechamiento (sin merma). 0.90 = 10% de merma técnica.'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('quantity')
            ->heading('Ingredientes y Sub-recetas del Platillo / Combo')
            ->description('Define los insumos, materias primas, productos directos o sub-recetas compuestas que conforman este producto.')
            ->columns([
                TextColumn::make('ingredient.name')
                    ->label('Ingrediente / Sub-Producto')
                    ->searchable()
                    ->weight('bold')
                    ->description(function (Recipe $record): string {
                        $ingredient = $record->ingredient;
                        if (! $ingredient) {
                            return '';
                        }
                        $sku = $ingredient->sku ?? $ingredient->code ?? '';

                        return "SKU: {$sku}";
                    }),
                TextColumn::make('ingredient_type_label')
                    ->label('Tipo de Ítem')
                    ->state(function (Recipe $record): string {
                        $ingredient = $record->ingredient;
                        if (! $ingredient instanceof Product) {
                            return 'Desconocido';
                        }

                        return match ($ingredient->inventory_type) {
                            Product::TYPE_COMPOUND => 'Sub-receta / Compuesto',
                            Product::TYPE_SIMPLE => 'Producto Directo',
                            Product::TYPE_RAW_MATERIAL => 'Materia Prima / Insumo',
                            default => $ingredient->inventory_type,
                        };
                    })
                    ->badge()
                    ->color(function (Recipe $record): string {
                        $ingredient = $record->ingredient;
                        if (! $ingredient instanceof Product) {
                            return 'gray';
                        }

                        return match ($ingredient->inventory_type) {
                            Product::TYPE_COMPOUND => 'purple',
                            Product::TYPE_SIMPLE => 'info',
                            Product::TYPE_RAW_MATERIAL => 'warning',
                            default => 'gray',
                        };
                    }),
                TextColumn::make('quantity')
                    ->label('Cantidad')
                    ->numeric(4)
                    ->sortable(),
                TextColumn::make('unit_of_measure')
                    ->label('Unidad')
                    ->state(fn (Recipe $record) => $record->ingredient instanceof Product ? $record->ingredient->getUnitOfMeasure() : 'pza')
                    ->badge(),
                TextColumn::make('yield_factor')
                    ->label('Rendimiento (Yield)')
                    ->formatStateUsing(fn ($state) => ((float) $state * 100).'%')
                    ->sortable(),
                TextColumn::make('unit_cost')
                    ->label('Costo Unitario')
                    ->state(function (Recipe $record): float {
                        $ingredient = $record->ingredient;
                        if (! $ingredient instanceof Product) {
                            return 0.0;
                        }

                        return app(RecipeCostCalculator::class)->calculateUnitCost($ingredient);
                    })
                    ->money('VES'),
                TextColumn::make('total_cost')
                    ->label('Costo Aportado')
                    ->state(function (Recipe $record): float {
                        $ingredient = $record->ingredient;
                        if (! $ingredient instanceof Product) {
                            return 0.0;
                        }
                        $unitCost = app(RecipeCostCalculator::class)->calculateUnitCost($ingredient);
                        $qty = (float) $record->quantity;
                        $yield = (float) ($record->yield_factor > 0 ? $record->yield_factor : 1.0);

                        return round(($qty / $yield) * $unitCost, 2);
                    })
                    ->money('VES')
                    ->weight('bold'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Agregar Ingrediente')
                    ->mutateFormDataUsing(function (array $data, RelationManager $livewire): array {
                        /** @var Product $owner */
                        $owner = $livewire->getOwnerRecord();
                        $ingredientId = isset($data['ingredient_id']) ? (int) $data['ingredient_id'] : 0;
                        $ingredient = $ingredientId > 0 ? Product::find($ingredientId) : null;

                        if ($ingredient instanceof Product) {
                            if ($owner->wouldCreateRecipeCycle($ingredient->id)) {
                                throw new \InvalidArgumentException("No se puede agregar [{$ingredient->name}] porque generaría una referencia circular en la receta.");
                            }

                            $data['ingredient_type'] = $ingredient->inventory_type === Product::TYPE_RAW_MATERIAL
                                ? 'raw_material'
                                : 'product';
                        }

                        return $data;
                    })
                    ->after(function (RelationManager $livewire): void {
                        /** @var Product $product */
                        $product = $livewire->getOwnerRecord();
                        $product->cost = app(RecipeCostCalculator::class)->calculateUnitCost($product);
                        $product->average_cost = $product->cost;
                        $product->save();
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateFormDataUsing(function (array $data, RelationManager $livewire): array {
                        /** @var Product $owner */
                        $owner = $livewire->getOwnerRecord();
                        $ingredientId = isset($data['ingredient_id']) ? (int) $data['ingredient_id'] : 0;
                        $ingredient = $ingredientId > 0 ? Product::find($ingredientId) : null;

                        if ($ingredient instanceof Product) {
                            if ($owner->wouldCreateRecipeCycle($ingredient->id)) {
                                throw new \InvalidArgumentException("No se puede agregar [{$ingredient->name}] porque generaría una referencia circular en la receta.");
                            }

                            $data['ingredient_type'] = $ingredient->inventory_type === Product::TYPE_RAW_MATERIAL
                                ? 'raw_material'
                                : 'product';
                        }

                        return $data;
                    })
                    ->after(function (RelationManager $livewire) {
                        /** @var Product $product */
                        $product = $livewire->getOwnerRecord();
                        $product->cost = app(RecipeCostCalculator::class)->calculateUnitCost($product);
                        $product->average_cost = $product->cost;
                        $product->save();
                    }),
                DeleteAction::make()
                    ->after(function (RelationManager $livewire) {
                        /** @var Product $product */
                        $product = $livewire->getOwnerRecord();
                        $product->cost = app(RecipeCostCalculator::class)->calculateUnitCost($product);
                        $product->average_cost = $product->cost;
                        $product->save();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->after(function (RelationManager $livewire) {
                            /** @var Product $product */
                            $product = $livewire->getOwnerRecord();
                            $product->cost = app(RecipeCostCalculator::class)->calculateUnitCost($product);
                            $product->average_cost = $product->cost;
                            $product->save();
                        }),
                ]),
            ]);
    }
}
