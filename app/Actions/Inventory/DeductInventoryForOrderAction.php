<?php

namespace App\Actions\Inventory;

use App\Contracts\Inventory\StockableInterface;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DeductInventoryForOrderAction
{
    /**
     * Deduct inventory atomically based on order items (recursive BOM recipes or direct product stock).
     *
     * @param  Collection<int, array{product: Product, quantity: int}>  $items
     */
    public function execute(Collection $items, ?User $user = null, ?int $orderId = null): void
    {
        DB::transaction(function () use ($items, $user, $orderId): void {
            foreach ($items as $entry) {
                $product = $entry['product'];
                $orderedQty = (float) $entry['quantity'];

                $this->deductItem(
                    $product,
                    $orderedQty,
                    $user,
                    $orderId,
                    "Venta orden #{$orderId} ({$product->name})"
                );
            }
        });
    }

    /**
     * Recursively deduct stock for products, raw materials, and nested combos using row locks.
     *
     * @param  array<int, int>  $visitedIds
     */
    public function deductItem(
        StockableInterface $item,
        float $quantity,
        ?User $user = null,
        ?int $orderId = null,
        string $reason = '',
        array $visitedIds = []
    ): void {
        if ($item instanceof Product) {
            if (in_array($item->id, $visitedIds, true)) {
                return;
            }
            $visitedIds[] = $item->id;

            // Case 1: Compound product / Combo / Bundle with nested recipes
            if ($item->inventory_type === Product::TYPE_COMPOUND) {
                $recipes = $item->getIngredients();

                foreach ($recipes as $recipe) {
                    $ingredient = $recipe->ingredient;
                    if (! $ingredient instanceof StockableInterface) {
                        continue;
                    }

                    $yield = (float) ($recipe->yield_factor > 0 ? $recipe->yield_factor : 1.0);
                    $qtyNeededPerUnit = (float) $recipe->quantity / $yield;
                    $totalConsumedQty = round($quantity * $qtyNeededPerUnit, 4);

                    $this->deductItem(
                        $ingredient,
                        $totalConsumedQty,
                        $user,
                        $orderId,
                        "Consumo combo/receta para {$quantity}x {$item->name} (Orden #{$orderId})",
                        $visitedIds
                    );
                }

                return;
            }

            // Case 2: Simple product or Raw material — lock row before mutating stock
            $lockedProduct = Product::query()
                ->whereKey($item->id)
                ->lockForUpdate()
                ->first();

            if ($lockedProduct !== null) {
                $lockedProduct->updateStock(-$quantity, $lockedProduct->getAverageCost());
            }

            return;
        }

        // Fallback for non-Product StockableInterface implementations
        $item->updateStock(-$quantity, $item->getAverageCost());
    }
}
