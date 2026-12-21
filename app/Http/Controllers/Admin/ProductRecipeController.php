<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveRecipeRequest;
use App\Models\Product;
use App\Models\Recipe;
use App\Services\Inventory\RecipeCostCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ProductRecipeController extends Controller
{
    public function store(SaveRecipeRequest $request, Product $product, RecipeCostCalculator $costCalculator): RedirectResponse
    {
        $this->ensureCompoundEditable($product);

        $validated = $request->validated();
        $ingredient = Product::findOrFail((int) $validated['ingredient_id']);

        if ($product->wouldCreateRecipeCycle($ingredient->id)) {
            throw ValidationException::withMessages([
                'ingredient_id' => "No se puede agregar [{$ingredient->name}] porque generaría una referencia circular en la receta.",
            ]);
        }

        Recipe::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'ingredient_type' => $ingredient->inventory_type === Product::TYPE_RAW_MATERIAL
                ? 'raw_material'
                : 'product',
            'quantity' => (float) $validated['quantity'],
            'yield_factor' => (float) $validated['yield_factor'],
        ]);

        $this->recalculateProductCost($product, $costCalculator);

        return back()->with('success', 'Ingrediente agregado a la receta.');
    }

    public function update(SaveRecipeRequest $request, Product $product, Recipe $recipe, RecipeCostCalculator $costCalculator): RedirectResponse
    {
        $this->ensureCompoundEditable($product);
        abort_unless($recipe->product_id === $product->id, 404);

        $validated = $request->validated();
        $ingredient = Product::findOrFail((int) $validated['ingredient_id']);

        if ($product->wouldCreateRecipeCycle($ingredient->id)) {
            throw ValidationException::withMessages([
                'ingredient_id' => "No se puede agregar [{$ingredient->name}] porque generaría una referencia circular en la receta.",
            ]);
        }

        $recipe->update([
            'ingredient_id' => $ingredient->id,
            'ingredient_type' => $ingredient->inventory_type === Product::TYPE_RAW_MATERIAL
                ? 'raw_material'
                : 'product',
            'quantity' => (float) $validated['quantity'],
            'yield_factor' => (float) $validated['yield_factor'],
        ]);

        $this->recalculateProductCost($product, $costCalculator);

        return back()->with('success', 'Ingrediente actualizado correctamente.');
    }

    public function destroy(Product $product, Recipe $recipe, RecipeCostCalculator $costCalculator): RedirectResponse
    {
        $this->ensureCompoundEditable($product);
        abort_unless($recipe->product_id === $product->id, 404);

        $recipe->delete();
        $this->recalculateProductCost($product, $costCalculator);

        return back()->with('success', 'Ingrediente eliminado de la receta.');
    }

    public function bulkDestroy(Request $request, Product $product, RecipeCostCalculator $costCalculator): RedirectResponse
    {
        $this->ensureCompoundEditable($product);

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:recipes,id'],
        ]);

        /** @var list<int> $ids */
        $ids = $validated['ids'];
        $deleted = Recipe::query()
            ->where('product_id', $product->id)
            ->whereIn('id', $ids)
            ->delete();

        $this->recalculateProductCost($product, $costCalculator);

        return back()->with('success', "{$deleted} ingrediente(s) eliminado(s) de la receta.");
    }

    protected function ensureCompoundEditable(Product $product): void
    {
        Gate::authorize('update', $product);
        abort_unless($product->inventory_type === Product::TYPE_COMPOUND, 422, 'Solo los productos compuestos tienen lista de materiales (BOM).');
    }

    protected function recalculateProductCost(Product $product, RecipeCostCalculator $costCalculator): void
    {
        $product->refresh();
        $product->load('recipes.ingredient');
        $unitCost = $costCalculator->calculateUnitCost($product);
        $product->cost = $unitCost;
        $product->average_cost = $unitCost;
        $product->save();
    }
}
