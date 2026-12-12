<?php

namespace App\Actions\Orders;

use App\Models\Order;
use App\Services\Billing\TaxCalculationService;

class CalculateOrderTotalsAction
{
    public function __construct(
        protected TaxCalculationService $taxService
    ) {}

    /**
     * Recompute and save subtotal, LIVA tax (extracted from tax-inclusive product prices),
     * and total on an order while preserving existing discount and tip unless explicitly provided.
     */
    public function execute(
        Order $order,
        ?float $fallbackTaxRate = null,
        ?float $discount = null,
        ?float $tip = null
    ): Order {
        $items = $order->items()->with('product')->get();
        $subtotal = 0.0;
        $totalTax = 0.0;

        foreach ($items as $item) {
            $itemSubtotal = (float) $item->subtotal;
            $subtotal += $itemSubtotal;

            $product = $item->product;
            $itemRate = $item->tax_rate !== null
                ? (float) $item->tax_rate
                : (float) ($product !== null ? $product->tax_rate : ($fallbackTaxRate !== null ? $fallbackTaxRate * 100 : 16.0));

            $extracted = $this->taxService->extractIncludedTax($itemSubtotal, $itemRate);
            $itemTax = $extracted['tax'];
            $totalTax += $itemTax;

            if ($item->tax === null || abs((float) $item->tax - $itemTax) > 0.001 || $item->tax_rate === null || abs((float) $item->tax_rate - $itemRate) > 0.001) {
                $item->update([
                    'tax_rate' => $itemRate,
                    'tax' => $itemTax,
                ]);
            }
        }

        $effectiveDiscount = $discount !== null ? max(0.0, round($discount, 2)) : (float) ($order->discount ?? 0.0);
        $effectiveTip = $tip !== null ? max(0.0, round($tip, 2)) : (float) ($order->tip ?? 0.0);

        if ($effectiveDiscount > 0.0 && $subtotal > 0.0) {
            $ratio = max(0.0, min(1.0, ($subtotal - $effectiveDiscount) / $subtotal));
            $totalTax = round($totalTax * $ratio, 2);
        }

        // Product prices already include IVA, so IVA is not added on top of subtotal.
        $total = max(0.0, round($subtotal - $effectiveDiscount + $effectiveTip, 2));

        $order->update([
            'subtotal' => round($subtotal, 2),
            'tax' => round($totalTax, 2),
            'discount' => $effectiveDiscount,
            'tip' => $effectiveTip,
            'total' => $total,
        ]);

        return $order->fresh() ?? $order;
    }
}
