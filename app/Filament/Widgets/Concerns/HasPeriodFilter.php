<?php

namespace App\Filament\Widgets\Concerns;

use Carbon\Carbon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

trait HasPeriodFilter
{
    use InteractsWithPageFilters;

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function getPeriodDates(): array
    {
        $preset = $this->pageFilters['preset'] ?? 'this_month';
        $start = $this->pageFilters['startDate'] ?? null;
        $end = $this->pageFilters['endDate'] ?? null;

        return match ($preset) {
            'today' => [now()->startOfDay(), now()->endOfDay()],
            'yesterday' => [now()->subDay()->startOfDay(), now()->subDay()->endOfDay()],
            'this_week' => [now()->startOfWeek(), now()->endOfWeek()],
            'this_month' => [now()->startOfMonth(), now()->endOfMonth()],
            default => [
                $start ? Carbon::parse($start)->startOfDay() : now()->startOfMonth(),
                $end ? Carbon::parse($end)->endOfDay() : now()->endOfDay(),
            ],
        };
    }
}
