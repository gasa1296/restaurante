<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Analytics\AdminAnalyticsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request, AdminAnalyticsService $analytics): Response
    {
        $preset = (string) $request->string('preset', 'this_month');
        if (! in_array($preset, ['today', 'yesterday', 'this_week', 'this_month', 'custom'], true)) {
            $preset = 'this_month';
        }

        $startInput = $request->filled('startDate') ? (string) $request->string('startDate') : null;
        $endInput = $request->filled('endDate') ? (string) $request->string('endDate') : null;

        [$startDate, $endDate] = $analytics->resolvePeriodDates($preset, $startInput, $endInput);

        $search = $request->filled('search') ? (string) $request->string('search') : null;
        $sort = (string) $request->string('sort', 'sold_units');
        $direction = (string) $request->string('direction', 'desc');
        $perPage = (int) $request->integer('per_page', 5);

        return Inertia::render('Admin/Dashboard', [
            'filters' => [
                'preset' => $preset,
                'startDate' => $startInput ?? $startDate->toDateString(),
                'endDate' => $endInput ?? $endDate->toDateString(),
                'search' => $search ?? '',
                'sort' => $sort,
                'direction' => strtolower($direction) === 'asc' ? 'asc' : 'desc',
                'per_page' => in_array($perPage, [5, 10, 25], true) ? $perPage : 5,
            ],
            'stats' => $analytics->getStats($startDate, $endDate),
            'salesTrend' => $analytics->getSalesTrend($startDate, $endDate),
            'stationSales' => $analytics->getStationSales($startDate, $endDate),
            'topProducts' => $analytics->getTopProducts(
                startDate: $startDate,
                endDate: $endDate,
                search: $search,
                sort: $sort,
                direction: $direction,
                perPage: $perPage
            ),
        ]);
    }
}
