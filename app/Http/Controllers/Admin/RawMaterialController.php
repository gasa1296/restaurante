<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveRawMaterialRequest;
use App\Models\RawMaterial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RawMaterialController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', RawMaterial::class);

        $search = trim((string) $request->string('search', ''));
        $sort = (string) $request->string('sort', 'name');
        $direction = strtolower((string) $request->string('direction', 'asc')) === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->integer('per_page', 15);
        $safePerPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 15;

        $allowedSorts = ['name', 'code', 'unit_of_measure', 'current_stock', 'minimum_stock', 'average_cost', 'created_at', 'updated_at'];
        $sortColumn = in_array($sort, $allowedSorts, true) ? $sort : 'name';

        $query = RawMaterial::query();

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('unit_of_measure', 'like', "%{$search}%");
            });
        }

        $user = $request->user();

        $rawMaterials = $query
            ->orderBy($sortColumn, $direction)
            ->paginate($safePerPage)
            ->withQueryString()
            ->through(fn (RawMaterial $material): array => [
                'id' => $material->id,
                'name' => $material->name,
                'code' => $material->code ?: $material->sku,
                'unit_of_measure' => $material->getUnitOfMeasure(),
                'current_stock' => round((float) $material->current_stock, 3),
                'minimum_stock' => round((float) $material->minimum_stock, 3),
                'average_cost' => round((float) $material->average_cost, 2),
                'is_active' => $material->is_active,
                'created_at' => $material->created_at?->format('d/m/Y H:i'),
                'updated_at' => $material->updated_at?->format('d/m/Y H:i'),
            ]);

        return Inertia::render('Admin/RawMaterials/Index', [
            'rawMaterials' => $rawMaterials,
            'filters' => [
                'search' => $search,
                'sort' => $sortColumn,
                'direction' => $direction,
                'per_page' => $safePerPage,
            ],
            'can_manage_catalog' => (bool) $user?->can('catalog.manage'),
            'can_adjust_stock' => (bool) $user?->can('inventory.adjust-stock'),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', RawMaterial::class);

        return Inertia::render('Admin/RawMaterials/Form', [
            'rawMaterial' => null,
            'can_adjust_stock' => (bool) $request->user()?->can('inventory.adjust-stock'),
        ]);
    }

    public function store(SaveRawMaterialRequest $request): RedirectResponse
    {
        Gate::authorize('create', RawMaterial::class);

        $data = $request->validated();
        if (! $request->user()?->can('inventory.adjust-stock')) {
            $data['current_stock'] = 0.0;
        } else {
            $data['current_stock'] = (float) ($data['current_stock'] ?? 0.0);
        }

        $data['sku'] = (string) $data['code'];
        $data['cost'] = (float) $data['average_cost'];

        RawMaterial::create($data);

        return redirect()
            ->route('admin.raw-materials.index')
            ->with('success', 'Materia prima creada correctamente.');
    }

    public function edit(Request $request, RawMaterial $rawMaterial): Response
    {
        Gate::authorize('update', $rawMaterial);

        return Inertia::render('Admin/RawMaterials/Form', [
            'rawMaterial' => [
                'id' => $rawMaterial->id,
                'name' => $rawMaterial->name,
                'code' => $rawMaterial->code ?: $rawMaterial->sku,
                'unit_of_measure' => $rawMaterial->getUnitOfMeasure(),
                'current_stock' => (float) $rawMaterial->current_stock,
                'minimum_stock' => (float) $rawMaterial->minimum_stock,
                'average_cost' => (float) $rawMaterial->average_cost,
                'is_active' => $rawMaterial->is_active,
            ],
            'can_adjust_stock' => (bool) $request->user()?->can('inventory.adjust-stock'),
        ]);
    }

    public function update(SaveRawMaterialRequest $request, RawMaterial $rawMaterial): RedirectResponse
    {
        Gate::authorize('update', $rawMaterial);

        $data = $request->validated();
        if (! $request->user()?->can('inventory.adjust-stock')) {
            unset($data['current_stock']);
        } elseif (! array_key_exists('current_stock', $data) || $data['current_stock'] === null) {
            $data['current_stock'] = (float) $rawMaterial->current_stock;
        }

        $data['sku'] = (string) $data['code'];
        $data['cost'] = (float) $data['average_cost'];

        $rawMaterial->update($data);

        return redirect()
            ->route('admin.raw-materials.index')
            ->with('success', 'Materia prima actualizada correctamente.');
    }

    public function destroy(RawMaterial $rawMaterial): RedirectResponse
    {
        Gate::authorize('delete', $rawMaterial);

        $rawMaterial->delete();

        return redirect()
            ->route('admin.raw-materials.index')
            ->with('success', 'Materia prima eliminada correctamente.');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        Gate::authorize('deleteAny', RawMaterial::class);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:products,id'],
        ]);

        /** @var list<int> $ids */
        $ids = $validated['ids'];
        $deleted = 0;

        foreach (RawMaterial::whereIn('id', $ids)->get() as $material) {
            if ($request->user()?->can('delete', $material)) {
                $material->delete();
                $deleted++;
            }
        }

        return redirect()
            ->route('admin.raw-materials.index')
            ->with('success', "{$deleted} materia(s) prima(s) eliminada(s) correctamente.");
    }
}
