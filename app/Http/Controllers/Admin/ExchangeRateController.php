<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExchangeRate;
use App\Services\Currency\ExchangeRateService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ExchangeRateController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ExchangeRate::class);

        $search = trim((string) $request->string('search', ''));
        $sort = (string) $request->string('sort', 'fetched_at');
        $direction = strtolower((string) $request->string('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        $perPage = (int) $request->integer('per_page', 15);
        $safePerPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 15;

        $allowedSorts = ['currency', 'rate', 'source', 'fetched_at', 'created_at'];
        $sortColumn = in_array($sort, $allowedSorts, true) ? $sort : 'fetched_at';

        $query = ExchangeRate::query();

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('currency', 'like', "%{$search}%")
                    ->orWhere('source', 'like', "%{$search}%");
            });
        }

        $rates = $query
            ->orderBy($sortColumn, $direction)
            ->orderByDesc('id')
            ->paginate($safePerPage)
            ->withQueryString()
            ->through(fn (ExchangeRate $rate): array => [
                'id' => $rate->id,
                'currency' => $rate->currency,
                'rate' => round((float) $rate->rate, 4),
                'source' => $rate->source,
                'fetched_at' => $rate->fetched_at->format('d/m/Y H:i'),
                'created_at' => $rate->created_at?->format('d/m/Y H:i'),
            ]);

        return Inertia::render('Admin/ExchangeRates/Index', [
            'rates' => $rates,
            'filters' => [
                'search' => $search,
                'sort' => $sortColumn,
                'direction' => $direction,
                'per_page' => $safePerPage,
            ],
            'can_sync' => (bool) $request->user()?->can('create', ExchangeRate::class),
        ]);
    }

    public function sync(ExchangeRateService $service): RedirectResponse
    {
        Gate::authorize('create', ExchangeRate::class);

        $rates = $service->syncRates();

        return back()->with(
            'success',
            "Tasas de cambio actualizadas — USD: {$rates['USD']} VES | EUR: {$rates['EUR']} VES"
        );
    }
}
