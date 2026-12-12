<?php

namespace App\Services\Inventory;

use App\Contracts\Inventory\StockableInterface;
use App\Models\Product;
use App\Services\Currency\ExchangeRateService;

class RecipeCostCalculator
{
    protected ExchangeRateService $currencyService;

    public function __construct(?ExchangeRateService $currencyService = null)
    {
        $this->currencyService = $currencyService ?? app(ExchangeRateService::class);
    }

    /**
     * Calculate total unit production cost from BOM in base currency (VES).
     *
     * @param  array<int, int>  $visitedIds
     */
    public function calculateUnitCost(Product $product, array $visitedIds = []): float
    {
        if (in_array($product->id, $visitedIds, true)) {
            return 0.0;
        }
        $visitedIds[] = $product->id;

        if ($product->inventory_type === Product::TYPE_SIMPLE || $product->inventory_type === Product::TYPE_RAW_MATERIAL) {
            return (float) ($product->average_cost ?: $product->cost);
        }

        $recipes = $product->getIngredients();
        $totalCost = 0.0;

        foreach ($recipes as $recipe) {
            $ingredient = $recipe->ingredient;
            if (! $ingredient instanceof StockableInterface) {
                continue;
            }

            $qty = (float) $recipe->quantity;
            $yield = (float) ($recipe->yield_factor > 0 ? $recipe->yield_factor : 1.0);
            $effectiveQty = $qty / $yield;

            $ingredientCost = ($ingredient instanceof Product)
                ? $this->calculateUnitCost($ingredient, $visitedIds)
                : $ingredient->getAverageCost();

            $totalCost += ($effectiveQty * $ingredientCost);
        }

        return round($totalCost, 4);
    }

    /**
     * Calculate monetary gross profit in VES (Precio VES - Costo VES).
     */
    public function calculateGrossProfit(Product $product): float
    {
        $priceVes = $product->getPriceInCurrency('VES', null, $this->currencyService);
        $cost = $this->calculateUnitCost($product);

        return round($priceVes - $cost, 2);
    }

    /**
     * Calculate gross profit margin percentage ((Precio VES - Costo VES) / Precio VES * 100).
     */
    public function calculateGrossMarginPercentage(Product $product): float
    {
        $priceVes = $product->getPriceInCurrency('VES', null, $this->currencyService);
        if ($priceVes <= 0.0) {
            return 0.0;
        }

        $cost = $this->calculateUnitCost($product);
        $profit = $priceVes - $cost;

        return round(($profit / $priceVes) * 100, 2);
    }

    /**
     * Return visual indicator color for margin:
     * - 'success' (green): >= 60%
     * - 'warning' (yellow): 30% - 59.9%
     * - 'danger' (red): < 30%
     */
    public function getMarginColor(Product $product): string
    {
        $margin = $this->calculateGrossMarginPercentage($product);

        if ($margin >= 60.0) {
            return 'success';
        }

        if ($margin >= 30.0) {
            return 'warning';
        }

        return 'danger';
    }
}
