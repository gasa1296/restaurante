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

        $invoices = Invoice::where('status', 'paid')
            ->whereBetween('issued_at', [$startDate, $endDate])
            ->get(['issued_at', 'total']);

        $diffInDays = $startDate->diffInDays($endDate);

        if ($diffInDays <= 1) {
            // Group by hour
            $labels = [];
            $salesData = [];
            for ($h = 0; $h < 24; $h++) {
                $hourStr = sprintf('%02d:00', $h);
                $labels[] = $hourStr;
                $salesData[$hourStr] = 0.0;
            }

            foreach ($invoices as $inv) {
                $hStr = $inv->issued_at->format('H:00');
                if (isset($salesData[$hStr])) {
                    $salesData[$hStr] += (float) $inv->total;
                }
            }

            return [
                'datasets' => [
                    [
                        'label' => 'Ventas por Hora ($)',
                        'data' => array_values($salesData),
                        'borderColor' => '#10b981',
                        'backgroundColor' => 'rgba(16, 185, 129, 0.1)',
                        'fill' => true,
                    ],
                ],
                'labels' => $labels,
            ];
        }

        // Group by day
        $period = CarbonPeriod::create($startDate, '1 day', $endDate);
        $labels = [];
        $salesData = [];

        foreach ($period as $date) {
            $key = $date->format('Y-m-d');
            $labels[] = $date->format('d M');
            $salesData[$key] = 0.0;
        }

        foreach ($invoices as $inv) {
            $key = $inv->issued_at->format('Y-m-d');
            if (isset($salesData[$key])) {
                $salesData[$key] += (float) $inv->total;
            }
        }

        return [
            'datasets' => [
                [
                    'label' => 'Ventas Diarias ($)',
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
