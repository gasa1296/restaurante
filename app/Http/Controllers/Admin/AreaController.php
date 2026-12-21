<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveAreaRequest;
use App\Models\Area;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AreaController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Area::class);

        $search = trim((string) $request->string('search', ''));
        $sort = (string) $request->string('sort', 'sort_order');
        $direction = strtolower((string) $request->string('direction', 'asc')) === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->integer('per_page', 15);
        $safePerPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 15;

        $allowedSorts = ['name', 'sort_order', 'is_active', 'created_at', 'updated_at'];
        $sortColumn = in_array($sort, $allowedSorts, true) ? $sort : 'sort_order';

        $query = Area::query()->withCount('diningTables');

        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        $areas = $query
            ->orderBy($sortColumn, $direction)
            ->orderBy('name')
            ->paginate($safePerPage)
            ->withQueryString()
            ->through(fn (Area $area): array => [
                'id' => $area->id,
                'name' => $area->name,
                'sort_order' => $area->sort_order,
                'is_active' => $area->is_active,
                'dining_tables_count' => (int) ($area->getAttribute('dining_tables_count') ?? 0),
                'created_at' => $area->created_at?->format('d/m/Y H:i'),
                'updated_at' => $area->updated_at?->format('d/m/Y H:i'),
            ]);

        return Inertia::render('Admin/Areas/Index', [
            'areas' => $areas,
            'filters' => [
                'search' => $search,
                'sort' => $sortColumn,
                'direction' => $direction,
                'per_page' => $safePerPage,
            ],
            'can_manage' => (bool) $request->user()?->can('catalog.manage'),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Area::class);

        return Inertia::render('Admin/Areas/Form', [
            'area' => null,
        ]);
    }

    public function store(SaveAreaRequest $request): RedirectResponse
    {
        Gate::authorize('create', Area::class);

        Area::create($request->validated());

        return redirect()
            ->route('admin.areas.index')
            ->with('success', 'Área creada correctamente.');
    }

    public function edit(Area $area): Response
    {
        Gate::authorize('update', $area);

        return Inertia::render('Admin/Areas/Form', [
            'area' => [
                'id' => $area->id,
                'name' => $area->name,
                'sort_order' => $area->sort_order,
                'is_active' => $area->is_active,
            ],
        ]);
    }

    public function update(SaveAreaRequest $request, Area $area): RedirectResponse
    {
        Gate::authorize('update', $area);

        $area->update($request->validated());

        return redirect()
            ->route('admin.areas.index')
            ->with('success', 'Área actualizada correctamente.');
    }

    public function destroy(Area $area): RedirectResponse
    {
        Gate::authorize('delete', $area);

        $area->delete();

        return redirect()
            ->route('admin.areas.index')
            ->with('success', 'Área eliminada correctamente.');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        Gate::authorize('deleteAny', Area::class);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:areas,id'],
        ]);

        /** @var list<int> $ids */
        $ids = $validated['ids'];
        $deleted = 0;

        foreach (Area::whereIn('id', $ids)->get() as $area) {
            if ($request->user()?->can('delete', $area)) {
                $area->delete();
                $deleted++;
            }
        }

        return redirect()
            ->route('admin.areas.index')
            ->with('success', "{$deleted} área(s) eliminada(s) correctamente.");
    }
}
