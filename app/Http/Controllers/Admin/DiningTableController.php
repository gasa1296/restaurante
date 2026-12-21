<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveDiningTableRequest;
use App\Models\Area;
use App\Models\DiningTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DiningTableController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', DiningTable::class);

        $search = trim((string) $request->string('search', ''));
        $areaId = $request->filled('area_id') ? (int) $request->integer('area_id') : null;
        $sort = (string) $request->string('sort', 'identifier');
        $direction = strtolower((string) $request->string('direction', 'asc')) === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->integer('per_page', 15);
        $safePerPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 15;

        $allowedSorts = ['identifier', 'capacity', 'status', 'position_x', 'position_y', 'created_at', 'updated_at'];
        $sortColumn = in_array($sort, $allowedSorts, true) ? $sort : 'identifier';

        $query = DiningTable::query()->with('area')->withCount('activeOrders');

        if ($areaId !== null && $areaId > 0) {
            $query->where('area_id', $areaId);
        }

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('identifier', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%")
                    ->orWhereHas('area', fn (Builder $aq) => $aq->where('name', 'like', "%{$search}%"));
            });
        }

        $tables = $query
            ->orderBy($sortColumn, $direction)
            ->paginate($safePerPage)
            ->withQueryString()
            ->through(fn (DiningTable $table): array => [
                'id' => $table->id,
                'area_id' => $table->area_id,
                'area_name' => $table->area->name ?? 'Sin área',
                'identifier' => $table->identifier,
                'capacity' => $table->capacity,
                'status' => $table->status,
                'position_x' => $table->position_x,
                'position_y' => $table->position_y,
                'has_active_orders' => ((int) ($table->getAttribute('active_orders_count') ?? 0)) > 0,
                'created_at' => $table->created_at?->format('d/m/Y H:i'),
                'updated_at' => $table->updated_at?->format('d/m/Y H:i'),
            ]);

        return Inertia::render('Admin/DiningTables/Index', [
            'tables' => $tables,
            'areas' => Area::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $search,
                'area_id' => $areaId ? (string) $areaId : '',
                'sort' => $sortColumn,
                'direction' => $direction,
                'per_page' => $safePerPage,
            ],
            'can_manage' => (bool) $request->user()?->can('catalog.manage'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', DiningTable::class);

        return Inertia::render('Admin/DiningTables/Form', [
            'table' => null,
            'areas' => Area::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(SaveDiningTableRequest $request): RedirectResponse
    {
        Gate::authorize('create', DiningTable::class);

        DiningTable::create($request->validated());

        return redirect()
            ->route('admin.dining-tables.index')
            ->with('success', 'Mesa creada correctamente.');
    }

    public function edit(DiningTable $diningTable): Response
    {
        Gate::authorize('update', $diningTable);

        return Inertia::render('Admin/DiningTables/Form', [
            'table' => [
                'id' => $diningTable->id,
                'area_id' => $diningTable->area_id,
                'identifier' => $diningTable->identifier,
                'capacity' => $diningTable->capacity,
                'status' => $diningTable->status,
                'position_x' => $diningTable->position_x,
                'position_y' => $diningTable->position_y,
            ],
            'areas' => Area::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(SaveDiningTableRequest $request, DiningTable $diningTable): RedirectResponse
    {
        Gate::authorize('update', $diningTable);

        $diningTable->update($request->validated());

        return redirect()
            ->route('admin.dining-tables.index')
            ->with('success', 'Mesa actualizada correctamente.');
    }

    public function destroy(DiningTable $diningTable): RedirectResponse
    {
        Gate::authorize('delete', $diningTable);

        $diningTable->delete();

        return redirect()
            ->route('admin.dining-tables.index')
            ->with('success', 'Mesa eliminada correctamente.');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        Gate::authorize('deleteAny', DiningTable::class);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:dining_tables,id'],
        ]);

        /** @var list<int> $ids */
        $ids = $validated['ids'];
        $deleted = 0;
        $skipped = 0;

        foreach (DiningTable::whereIn('id', $ids)->get() as $table) {
            if ($request->user()?->can('delete', $table)) {
                $table->delete();
                $deleted++;
            } else {
                $skipped++;
            }
        }

        $message = "{$deleted} mesa(s) eliminada(s) correctamente.";
        if ($skipped > 0) {
            $message .= " Se omitieron {$skipped} mesa(s) con comandas activas.";
        }

        return redirect()
            ->route('admin.dining-tables.index')
            ->with($deleted > 0 ? 'success' : 'warning', $message);
    }
}
