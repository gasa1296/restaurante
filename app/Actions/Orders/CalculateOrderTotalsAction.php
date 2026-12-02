<?php

namespace App\Actions\Orders;

use App\Models\Order;

class CalculateOrderTotalsAction
{
    /**
     * Recompute and save subtotal, tax (included in product prices), and total on an order.
     */
    public function execute(Order $order, ?float $fallbackTaxRate = null, float $discount = 0.0, float $tip = 0.0): Order
    {
        $items = $order->items()->with('product')->get();
        $subtotal = 0.0;
        $totalTax = 0.0;

        foreach ($items as $item) {
            $itemSubtotal = (float) $item->subtotal;
            $subtotal += $itemSubtotal;

            $itemRate = $item->tax_rate !== null
                ? (float) $item->tax_rate
                : (float) ($item->product?->tax_rate ?? ($fallbackTaxRate !== null ? $fallbackTaxRate * 100 : 16.0));

            $itemTax = round($itemSubtotal * ($itemRate / 100), 2);
            $totalTax += $itemTax;

            if ($item->tax !== $itemTax || $item->tax_rate !== $itemRate) {
                $item->update([
                    'tax_rate' => $itemRate,
                    'tax' => $itemTax,
                ]);
            }
        }

        if ($items->isEmpty() && $subtotal > 0) {
            $effectiveRate = $fallbackTaxRate ?? 0.16;
            $totalTax = round($subtotal * $effectiveRate, 2);
        }

        // Product prices already include IVA, so IVA is not added on top of subtotal.
        $total = max(0, round($subtotal - $discount + $tip, 2));

        $order->update([
            'subtotal' => round($subtotal, 2),
            'tax' => round($totalTax, 2),
            'discount' => $discount,
            'tip' => $tip,
            'total' => $total,
        ]);

        return $order->fresh();
    }
}
