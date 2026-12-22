<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveProductRequest;
use App\Http\Requests\Admin\UpdateProductStockRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Recipe;
use App\Services\Inventory\RecipeCostCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request, RecipeCostCalculator $costCalculator): Response
    {
        Gate::authorize('viewAny', Product::class);

        $search = trim((string) $request->string('search', ''));
        $rawInventoryType = (string) $request->string('inventory_type', '');
        $inventoryType = in_array($rawInventoryType, Product::CATALOG_TYPES, true) ? $rawInventoryType : '';
        $station = (string) $request->string('station', '');
        $sort = (string) $request->string('sort', 'name');
        $direction = strtolower((string) $request->string('direction', 'asc')) === 'desc' ? 'desc' : 'asc';
        $perPage = (int) $request->integer('per_page', 15);
        $safePerPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 15;

        $allowedSorts = ['name', 'sku', 'price', 'tax_rate', 'unit_of_measure', 'current_stock', 'created_at', 'updated_at'];
        $sortColumn = in_array($sort, $allowedSorts, true) ? $sort : 'name';

        $query = Product::query()
            ->whereIn('inventory_type', Product::CATALOG_TYPES)
            ->with(['category', 'recipes.ingredient'])
            ->withCount(['recipes', 'orderItems']);

        if ($inventoryType !== '') {
            $query->where('inventory_type', $inventoryType);
        }

        if ($station !== '') {
            $query->where('station', $station);
        }

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhereHas('category', fn (Builder $cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        $user = $request->user();
        $canManageCatalog = (bool) $user?->can('catalog.manage');
        $canAdjustStock = (bool) $user?->can('inventory.adjust-stock');

        $products = $query
            ->orderBy($sortColumn, $direction)
            ->paginate($safePerPage)
            ->withQueryString()
            ->through(function (Product $product) use ($costCalculator, $user): array {
                $unitCost = $costCalculator->calculateUnitCost($product);
                $grossProfit = $costCalculator->calculateGrossProfit($product);
                $grossMargin = $costCalculator->calculateGrossMarginPercentage($product);
                $marginColor = $costCalculator->getMarginColor($product);

                return [
                    'id' => $product->id,
                    'category_name' => $product->category->name ?? 'Sin categoría',
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'price' => round((float) $product->price, 2),
                    'currency' => $product->currency ?: 'VES',
                    'price_ves' => $product->getPriceVes(),
                    'price_usd' => $product->getPriceUsd(),
                    'price_eur' => $product->getPriceEur(),
                    'tax_rate' => round((float) $product->tax_rate, 1),
                    'calculated_cost' => round($unitCost, 2),
                    'gross_profit' => round($grossProfit, 2),
                    'gross_margin' => round($grossMargin, 2),
                    'margin_color' => $marginColor,
                    'inventory_type' => $product->inventory_type,
                    'recipes_count' => (int) ($product->getAttribute('recipes_count') ?? 0),
                    'station' => $product->station,
                    'unit_of_measure' => $product->getUnitOfMeasure(),
                    'current_stock' => round((float) $product->current_stock, 2),
                    'available_stock' => round($product->getCurrentStock(), 2),
                    'minimum_stock' => round((float) $product->minimum_stock, 2),
                    'image_display_url' => $product->image_url ? Storage::disk('public')->url($product->image_url) : null,
                    'is_active' => $product->is_active,
                    'allow_notes' => $product->allow_notes,
                    'is_direct_stock_managed' => $product->isDirectStockManaged(),
                    'can_update_stock' => (bool) $user?->can('updateStock', $product),
                    'can_delete' => (bool) $user?->can('delete', $product),
                    'created_at' => $product->created_at?->format('d/m/Y H:i'),
                    'updated_at' => $product->updated_at?->format('d/m/Y H:i'),
                ];
            });

        return Inertia::render('Admin/Products/Index', [
            'products' => $products,
            'filters' => [
                'search' => $search,
                'inventory_type' => $inventoryType,
                'station' => $station,
                'sort' => $sortColumn,
                'direction' => $direction,
                'per_page' => $safePerPage,
            ],
            'can_manage_catalog' => $canManageCatalog,
            'can_adjust_stock' => $canAdjustStock,
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Product::class);

        return Inertia::render('Admin/Products/Form', [
            'product' => null,
            'categories' => Category::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'can_adjust_stock' => (bool) $request->user()?->can('inventory.adjust-stock'),
            'recipes' => [],
            'recipe_candidates' => [],
        ]);
    }

    public function store(SaveProductRequest $request): RedirectResponse
    {
        Gate::authorize('create', Product::class);

        $data = $request->validated();
        unset($data['image'], $data['remove_image']);

        if (! $request->user()?->can('inventory.adjust-stock')) {
            $data['current_stock'] = 0.0;
        } else {
            $data['current_stock'] = (float) ($data['current_stock'] ?? 0.0);
        }

        $data['minimum_stock'] = (float) ($data['minimum_stock'] ?? 0.0);
        $data['code'] = (string) $data['sku'];

        if ($request->hasFile('image')) {
            $storedPath = $request->file('image')->store('products', 'public');
            if ($storedPath !== false) {
                $data['image_url'] = $storedPath;
            }
        }

        $product = Product::create($data);

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('success', 'Producto creado correctamente.');
    }

    public function edit(Request $request, Product $product, RecipeCostCalculator $costCalculator): Response
    {
        Gate::authorize('update', $product);
        $this->ensureCatalogProduct($product);

        $recipes = [];
        $recipeCandidates = [];

        if ($product->inventory_type === Product::TYPE_COMPOUND) {
            $product->load('recipes.ingredient');

            $recipes = $product->recipes->map(function (Recipe $recipe) use ($costCalculator): array {
                $ingredient = $recipe->ingredient;
                $unitCost = $ingredient instanceof Product
                    ? $costCalculator->calculateUnitCost($ingredient)
                    : 0.0;
                $qty = (float) $recipe->quantity;
                $yield = (float) ($recipe->yield_factor > 0 ? $recipe->yield_factor : 1.0);
                $totalCost = round(($qty / $yield) * $unitCost, 2);

                return [
                    'id' => $recipe->id,
                    'ingredient_id' => $recipe->ingredient_id,
                    'ingredient_name' => $ingredient instanceof Product ? $ingredient->name : 'Desconocido',
                    'ingredient_sku' => $ingredient instanceof Product ? ($ingredient->sku ?: ($ingredient->code ?? '')) : '',
                    'ingredient_inventory_type' => $ingredient instanceof Product ? $ingredient->inventory_type : 'unknown',
                    'quantity' => round($qty, 4),
                    'unit_of_measure' => $ingredient instanceof Product ? $ingredient->getUnitOfMeasure() : 'pza',
                    'yield_factor' => round($yield, 4),
                    'unit_cost' => round($unitCost, 2),
                    'total_cost' => $totalCost,
                ];
            })->values()->all();

            $recipeCandidates = Product::query()
                ->with('recipes.ingredient')
                ->where('id', '!=', $product->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->filter(fn (Product $p): bool => ! $product->wouldCreateRecipeCycle($p->id))
                ->map(function (Product $p) use ($costCalculator): array {
                    $typeLabel = match ($p->inventory_type) {
                        Product::TYPE_COMPOUND => 'Compuesto / Sub-receta',
                        Product::TYPE_SIMPLE => 'Producto Directo',
                        Product::TYPE_RAW_MATERIAL => 'Materia Prima / Insumo',
                        default => $p->inventory_type,
                    };
                    $uom = $p->getUnitOfMeasure();
                    $unitCost = $costCalculator->calculateUnitCost($p);
                    $costFormatted = number_format($unitCost, 2);

                    return [
                        'id' => $p->id,
                        'name' => $p->name,
                        'sku' => $p->sku,
                        'inventory_type' => $p->inventory_type,
                        'unit_of_measure' => $uom,
                        'unit_cost' => round($unitCost, 2),
                        'label' => "[{$typeLabel}] {$p->name} ({$p->sku}) - Costo: Bs. {$costFormatted} / {$uom}",
                    ];
                })
                ->values()
                ->all();
        }

        return Inertia::render('Admin/Products/Form', [
            'product' => [
                'id' => $product->id,
                'category_id' => $product->category_id,
                'name' => $product->name,
                'sku' => $product->sku,
                'price' => (float) $product->price,
                'currency' => $product->currency ?: 'VES',
                'promotional_price' => $product->promotional_price !== null ? (float) $product->promotional_price : null,
                'promo_starts_at' => $product->promo_starts_at?->format('Y-m-d\TH:i'),
                'promo_ends_at' => $product->promo_ends_at?->format('Y-m-d\TH:i'),
                'cost' => (float) $product->cost,
                'tax_rate' => (float) $product->tax_rate,
                'inventory_type' => $product->inventory_type,
                'station' => $product->station,
                'available_from' => $product->available_from ? substr($product->available_from, 0, 5) : null,
                'available_to' => $product->available_to ? substr($product->available_to, 0, 5) : null,
                'unit_of_measure' => $product->getUnitOfMeasure(),
                'minimum_stock' => (float) $product->minimum_stock,
                'current_stock' => (float) $product->current_stock,
                'image_display_url' => $product->image_url ? Storage::disk('public')->url($product->image_url) : null,
                'is_active' => $product->is_active,
                'allow_notes' => $product->allow_notes,
                'is_compound' => $product->inventory_type === Product::TYPE_COMPOUND,
                'calculated_cost' => round($costCalculator->calculateUnitCost($product), 2),
                'gross_profit' => round($costCalculator->calculateGrossProfit($product), 2),
                'gross_margin' => round($costCalculator->calculateGrossMarginPercentage($product), 2),
            ],
            'categories' => Category::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'can_adjust_stock' => (bool) $request->user()?->can('inventory.adjust-stock'),
            'recipes' => $recipes,
            'recipe_candidates' => $recipeCandidates,
        ]);
    }

    public function update(SaveProductRequest $request, Product $product): RedirectResponse
    {
        Gate::authorize('update', $product);
        $this->ensureCatalogProduct($product);

        $data = $request->validated();
        $removeImage = (bool) ($data['remove_image'] ?? false);
        unset($data['image'], $data['remove_image']);

        if (! $request->user()?->can('inventory.adjust-stock')) {
            unset($data['current_stock']);
        } elseif (! array_key_exists('current_stock', $data) || $data['current_stock'] === null) {
            $data['current_stock'] = (float) $product->current_stock;
        }

        $data['minimum_stock'] = (float) ($data['minimum_stock'] ?? 0.0);
        $data['code'] = (string) $data['sku'];

        if ($request->hasFile('image')) {
            if ($product->image_url) {
                Storage::disk('public')->delete($product->image_url);
            }
            $storedPath = $request->file('image')->store('products', 'public');
            if ($storedPath !== false) {
                $data['image_url'] = $storedPath;
            }
        } elseif ($removeImage && $product->image_url) {
            Storage::disk('public')->delete($product->image_url);
            $data['image_url'] = null;
        }

        $product->update($data);

        return redirect()
            ->route('admin.products.edit', $product)
            ->with('success', 'Producto actualizado correctamente.');
    }

    public function updateStock(UpdateProductStockRequest $request, Product $product): RedirectResponse
    {
        Gate::authorize('updateStock', $product);
        $this->ensureCatalogProduct($product);

        $validated = $request->validated();
        $product->update([
            'current_stock' => (float) $validated['current_stock'],
        ]);

        return back()->with('success', "Existencia de [{$product->name}] actualizada correctamente.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        Gate::authorize('delete', $product);
        $this->ensureCatalogProduct($product);

        if ($product->image_url) {
            Storage::disk('public')->delete($product->image_url);
        }

        $product->delete();

        return redirect()
            ->route('admin.products.index')
            ->with('success', 'Producto eliminado correctamente.');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        Gate::authorize('deleteAny', Product::class);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', Rule::exists('products', 'id')->whereIn('inventory_type', Product::CATALOG_TYPES)],
        ]);

        /** @var list<int> $ids */
        $ids = $validated['ids'];
        $deleted = 0;
        $skipped = 0;

        foreach (Product::whereIn('inventory_type', Product::CATALOG_TYPES)->whereIn('id', $ids)->get() as $product) {
            if ($request->user()?->can('delete', $product)) {
                if ($product->image_url) {
                    Storage::disk('public')->delete($product->image_url);
                }
                $product->delete();
                $deleted++;
            } else {
                $skipped++;
            }
        }

        $message = "{$deleted} producto(s) eliminado(s) correctamente.";
        if ($skipped > 0) {
            $message .= " Se omitieron {$skipped} producto(s) con historial de ventas.";
        }

        return redirect()
            ->route('admin.products.index')
            ->with($deleted > 0 ? 'success' : 'warning', $message);
    }

    protected function ensureCatalogProduct(Product $product): void
    {
        abort_unless($product->isCatalogProduct(), 404);
    }
}
