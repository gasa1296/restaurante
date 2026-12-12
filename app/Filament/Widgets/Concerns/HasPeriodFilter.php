<?php

namespace App\Filament\Widgets\Concerns;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

trait HasPeriodFilter
{
    use InteractsWithPageFilters;

    /**
     * @return array{0: CarbonInterface, 1: CarbonInterface}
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
                $start ? CarbonImmutable::parse((string) $start)->startOfDay() : now()->startOfMonth(),
                $end ? CarbonImmutable::parse((string) $end)->endOfDay() : now()->endOfDay(),
            ],
        };
    }
}
