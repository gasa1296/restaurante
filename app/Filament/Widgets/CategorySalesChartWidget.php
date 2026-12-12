<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasPeriodFilter;
use App\Models\Order;
use App\Models\OrderItem;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class CategorySalesChartWidget extends ChartWidget
{
    use HasPeriodFilter;

    protected static ?int $sort = 3;

    protected ?string $heading = 'Distribución por Estación & Categorías';

    protected ?string $description = 'Proporción de ingresos entre Cocina y Bar en el periodo';

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        [$startDate, $endDate] = $this->getPeriodDates();

        $stationSales = OrderItem::whereHas('order', function ($q) use ($startDate, $endDate) {
            $q->where('status', Order::STATUS_PAID)
                ->whereBetween('closed_at', [$startDate, $endDate]);
        })
            ->select('station', DB::raw('ROUND(SUM(quantity * (unit_price / 100.0)), 2) as total_sales'))
            ->groupBy('station')

            ->pluck('total_sales', 'station')
            ->all();

        $kitchenTotal = (float) ($stationSales['kitchen'] ?? 0);
        $barTotal = (float) ($stationSales['bar'] ?? 0);

        return [
            'datasets' => [
                [
                    'label' => 'Ventas por Estación (Bs.)',
                    'data' => [$kitchenTotal, $barTotal],
                    'backgroundColor' => [
                        '#f97316', // Orange for Kitchen
                        '#06b6d4', // Cyan for Bar
                    ],
                ],
            ],
            'labels' => [
                'Cocina (Platillos)',
                'Bar (Bebidas & Coctelería)',
            ],
        ];
    }
}
