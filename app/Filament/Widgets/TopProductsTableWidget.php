<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasPeriodFilter;
use App\Models\Order;
use App\Models\Product;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class TopProductsTableWidget extends BaseWidget
{
    use HasPeriodFilter;

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        [$startDate, $endDate] = $this->getPeriodDates();

        return $table
            ->heading('Top Productos Más Vendidos & Rendimiento')
            ->description('Ranking de platillos y bebidas por unidades vendidas e ingresos en el periodo')
            ->query(
                Product::query()
                    ->where('inventory_type', '!=', Product::TYPE_RAW_MATERIAL)
                    ->with(['category', 'recipes.ingredient'])
                    ->withSum(['orderItems as sold_units' => function (Builder $q) use ($startDate, $endDate): void {
                        $q->whereHas('order', function (Builder $oq) use ($startDate, $endDate): void {
                            $oq->where('status', Order::STATUS_PAID)
                                ->whereBetween('closed_at', [$startDate, $endDate]);
                        });
                    }], 'quantity')
                    ->withSum(['orderItems as total_revenue' => function (Builder $q) use ($startDate, $endDate): void {
                        $q->whereHas('order', function (Builder $oq) use ($startDate, $endDate): void {
                            $oq->where('status', Order::STATUS_PAID)
                                ->whereBetween('closed_at', [$startDate, $endDate]);
                        });
                    }], 'subtotal')
                    ->orderByDesc('sold_units')
            )
            ->columns([
                TextColumn::make('name')
                    ->label('Producto')
                    ->searchable()
                    ->weight('bold'),

                TextColumn::make('category.name')
                    ->label('Categoría')
                    ->badge()
                    ->color('gray'),

                TextColumn::make('station')
                    ->label('Estación')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state === 'kitchen' ? '🍳 Cocina' : '🍸 Bar')
                    ->color(fn ($state): string => $state === 'kitchen' ? 'warning' : 'info'),

                TextColumn::make('price')
                    ->label('Precio Venta')
                    ->money('VES')
                    ->alignEnd(),

                TextColumn::make('sold_units')
                    ->label('Uds. Vendidas')
                    ->default(0)
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('total_revenue')
                    ->label('Ingresos Generados')
                    ->formatStateUsing(fn ($state): string => 'Bs. '.number_format(((float) $state) / 100, 2))
                    ->default('Bs. 0.00')
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('available_stock')
                    ->label('Stock Disponible')
                    ->state(fn (Product $record): float => $record->getCurrentStock())
                    ->numeric(2)
                    ->badge()
                    ->color(fn ($state): string => (float) $state <= 5.0 ? 'danger' : 'success')
                    ->alignEnd(),
            ])
            ->defaultPaginationPageOption(5);
    }
}
