<?php

namespace App\Services\Analytics;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\RawMaterial;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AdminAnalyticsService
{
    /**
     * Resolve start and end timestamps from a preset or custom range.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    public function resolvePeriodDates(string $preset, ?string $startDate, ?string $endDate): array
    {
        return match ($preset) {
            'today' => [now()->startOfDay(), now()->endOfDay()],
            'yesterday' => [now()->subDay()->startOfDay(), now()->subDay()->endOfDay()],
            'this_week' => [now()->startOfWeek(), now()->endOfWeek()],
            'this_month' => [now()->startOfMonth(), now()->endOfMonth()],
            default => [
                $startDate ? CarbonImmutable::parse($startDate)->startOfDay() : now()->startOfMonth(),
                $endDate ? CarbonImmutable::parse($endDate)->endOfDay() : now()->endOfDay(),
            ],
        };
    }

    /**
     * Compute financial KPIs and continuous inventory valuation for the selected period.
     *
     * @return array{
     *     gross_sales: float,
     *     net_sales: float,
     *     taxes: float,
     *     tips: float,
     *     taxes_and_tips: float,
     *     average_ticket: float,
     *     total_orders: int,
     *     total_diners: int,
     *     inventory_valuation: float
     * }
     */
    public function getStats(CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        $invoicesQuery = Invoice::query()
            ->whereBetween('created_at', [$startDate, $endDate]);

        $grossSales = round(((float) (clone $invoicesQuery)->sum('total')) / 100, 2);
        $netSales = round(((float) (clone $invoicesQuery)->sum('subtotal')) / 100, 2);
        $taxes = round(((float) (clone $invoicesQuery)->sum('tax')) / 100, 2);
        $tips = round(((float) (clone $invoicesQuery)->sum('tip')) / 100, 2);

        $closedOrdersQuery = Order::query()
            ->where('status', Order::STATUS_PAID)
            ->whereBetween('closed_at', [$startDate, $endDate]);

        $totalOrders = (clone $closedOrdersQuery)->count();
        $totalDiners = (int) (clone $closedOrdersQuery)->sum('diners_count');
        $averageTicket = $totalOrders > 0 ? round($grossSales / $totalOrders, 2) : 0.0;

        $rawMaterialsValuation = round(
            (float) RawMaterial::query()->sum(DB::raw('(current_stock / 10000.0) * (average_cost / 10000.0)')),
            2
        );
        $productsValuation = round(
            (float) Product::query()
                ->where('inventory_type', Product::TYPE_SIMPLE)
                ->sum(DB::raw('(current_stock / 10000.0) * (cost / 10000.0)')),
            2
        );

        return [
            'gross_sales' => $grossSales,
            'net_sales' => $netSales,
            'taxes' => $taxes,
            'tips' => $tips,
            'taxes_and_tips' => round($taxes + $tips, 2),
            'average_ticket' => $averageTicket,
            'total_orders' => $totalOrders,
            'total_diners' => $totalDiners,
            'inventory_valuation' => round($rawMaterialsValuation + $productsValuation, 2),
        ];
    }

    /**
     * Build hourly (<= 1 day) or daily sales series for the trend chart.
     *
     * @return array{label: string, labels: list<string>, data: list<float>}
     */
    public function getSalesTrend(CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        $invoices = Invoice::query()
            ->whereBetween('created_at', [$startDate, $endDate])
            ->get(['created_at', 'total']);

        $diffInDays = $startDate->diffInDays($endDate);

        if ($diffInDays <= 1) {
            /** @var list<string> $labels */
            $labels = [];
            /** @var array<string, float> $salesData */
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
                'label' => 'Ventas por Hora (Bs.)',
                'labels' => $labels,
                'data' => array_values($salesData),
            ];
        }

        $period = CarbonPeriod::create($startDate, '1 day', $endDate);
        /** @var list<string> $labels */
        $labels = [];
        /** @var array<string, float> $salesData */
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
            'label' => 'Ventas Diarias (Bs.)',
            'labels' => $labels,
            'data' => array_values($salesData),
        ];
    }

    /**
     * Compute revenue split by preparation station (Kitchen vs Bar).
     *
     * @return array{labels: list<string>, data: list<float>, colors: list<string>}
     */
    public function getStationSales(CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        $stationSales = OrderItem::query()
            ->whereHas('order', function (Builder $q) use ($startDate, $endDate): void {
                $q->where('status', Order::STATUS_PAID)
                    ->whereBetween('closed_at', [$startDate, $endDate]);
            })
            ->select('station', DB::raw('ROUND(SUM(quantity * (unit_price / 100.0)), 2) as total_sales'))
            ->groupBy('station')
            ->pluck('total_sales', 'station')
            ->all();

        $kitchenTotal = round((float) ($stationSales['kitchen'] ?? 0), 2);
        $barTotal = round((float) ($stationSales['bar'] ?? 0), 2);

        return [
            'labels' => [
                'Cocina (Platillos)',
                'Bar (Bebidas & Coctelería)',
            ],
            'data' => [$kitchenTotal, $barTotal],
            'colors' => ['#f97316', '#06b6d4'],
        ];
    }

    /**
     * Paginated ranking of sellable products by sold units and revenue in the period.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function getTopProducts(
        CarbonInterface $startDate,
        CarbonInterface $endDate,
        ?string $search = null,
        string $sort = 'sold_units',
        string $direction = 'desc',
        int $perPage = 5
    ): LengthAwarePaginator {
        $allowedSorts = ['name', 'price', 'sold_units', 'total_revenue'];
        $sortColumn = in_array($sort, $allowedSorts, true) ? $sort : 'sold_units';
        $sortDirection = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $safePerPage = in_array($perPage, [5, 10, 25], true) ? $perPage : 5;

        $query = Product::query()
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
            }], 'subtotal');

        if ($search !== null && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(function (Builder $q) use ($term): void {
                $q->where('name', 'like', $term)
                    ->orWhereHas('category', fn (Builder $cq) => $cq->where('name', 'like', $term));
            });
        }

        $paginator = $query
            ->orderBy($sortColumn, $sortDirection)
            ->orderBy('name')
            ->paginate($safePerPage)
            ->withQueryString();

        $paginator->through(function (Product $product): array {
            $soldUnits = (int) ($product->getAttribute('sold_units') ?? 0);
            $rawRevenue = (float) ($product->getAttribute('total_revenue') ?? 0);

            return [
                'id' => $product->id,
                'name' => $product->name,
                'category_name' => $product->category->name ?? 'Sin categoría',
                'station' => $product->station,
                'price' => round((float) $product->price, 2),
                'sold_units' => $soldUnits,
                'total_revenue' => round($rawRevenue / 100, 2),
                'available_stock' => round($product->getCurrentStock(), 2),
            ];
        });

        /** @var LengthAwarePaginator<int, array<string, mixed>> $paginator */
        return $paginator;
    }
}
