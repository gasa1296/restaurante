<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasPeriodFilter;
use App\Models\Invoice;
use Carbon\CarbonPeriod;
use Filament\Widgets\ChartWidget;

class SalesTrendChartWidget extends ChartWidget
{
    use HasPeriodFilter;

    protected static ?int $sort = 2;

    protected ?string $heading = 'Tendencia de Ventas & Facturación';

    protected ?string $description = 'Evolución diaria del volumen de ventas durante el periodo seleccionado';

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        [$startDate, $endDate] = $this->getPeriodDates();

        $invoices = Invoice::query()
            ->whereBetween('created_at', [$startDate, $endDate])
            ->get(['created_at', 'total']);

        $diffInDays = $startDate->diffInDays($endDate);

        if ($diffInDays <= 1) {
            $labels = [];
            $salesData = [];
            for ($h = 0; $h < 24; $h++) {
                $hourStr = sprintf('%02d:00', $h);
                $labels[] = $hourStr;
                $salesData[$hourStr] = 0.0;
            }

            foreach ($invoices as $inv) {
                $hStr = $inv->created_at?->format('H:00');
                if ($hStr !== null && isset($salesData[$hStr])) {
                    $salesData[$hStr] = round($salesData[$hStr] + (float) $inv->total, 2);
                }
            }

            return [
                'datasets' => [
                    [
                        'label' => 'Ventas por Hora (Bs.)',
                        'data' => array_values($salesData),
                        'borderColor' => '#10b981',
                        'backgroundColor' => 'rgba(16, 185, 129, 0.1)',
                        'fill' => true,
                    ],
                ],
                'labels' => $labels,
            ];
        }

        $period = CarbonPeriod::create($startDate, '1 day', $endDate);
        $labels = [];
        $salesData = [];

        foreach ($period as $date) {
            $key = $date->format('Y-m-d');
            $labels[] = $date->format('d M');
            $salesData[$key] = 0.0;
        }

        foreach ($invoices as $inv) {
            $key = $inv->created_at?->format('Y-m-d');
            if ($key !== null && isset($salesData[$key])) {
                $salesData[$key] = round($salesData[$key] + (float) $inv->total, 2);
            }
        }

        return [
            'datasets' => [
                [
                    'label' => 'Ventas Diarias (Bs.)',
                    'data' => array_values($salesData),
                    'borderColor' => '#10b981',
                    'backgroundColor' => 'rgba(16, 185, 129, 0.15)',
                    'fill' => true,
                ],
            ],
            'labels' => $labels,
        ];
    }
}
