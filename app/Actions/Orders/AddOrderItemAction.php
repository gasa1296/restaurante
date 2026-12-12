<?php

namespace App\Actions\Orders;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\Billing\TaxCalculationService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AddOrderItemAction
{
    public function __construct(
        protected CalculateOrderTotalsAction $calculateTotals,
        protected TaxCalculationService $taxService
    ) {}

    /**
     * Add a product line to an active order with legal LIVA included-IVA extraction.
     *
     * @param  array<string, mixed>|null  $modifiers
     */
    public function execute(
        Order $order,
        Product $product,
        int $quantity = 1,
        ?array $modifiers = null
    ): OrderItem {
        if ($order->status !== Order::STATUS_ACTIVE) {
            throw new InvalidArgumentException("No se pueden añadir productos a una orden en estado [{$order->status}].");
        }

        if ($quantity <= 0) {
            throw new InvalidArgumentException('La cantidad debe ser mayor a cero.');
        }

        if (! $product->is_active) {
            throw new InvalidArgumentException("El producto '{$product->name}' no está activo en el menú.");
        }

        if (! $product->isAvailableNow()) {
            throw new InvalidArgumentException("El producto '{$product->name}' no está disponible en este horario (Horario permitido: {$product->available_from} a {$product->available_to}).");
        }

        return DB::transaction(function () use ($order, $product, $quantity, $modifiers): OrderItem {
            $unitPrice = $product->getPriceInCurrency('VES');
            $subtotal = round($unitPrice * $quantity, 2);
            $taxRate = $product->getTaxRate();
            $extracted = $this->taxService->extractIncludedTax($subtotal, $taxRate);

            $item = OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'tax_rate' => $taxRate,
                'subtotal' => $subtotal,
                'tax' => $extracted['tax'],
                'modifiers' => $modifiers,
                'station' => $product->station,
                'kds_status' => OrderItem::STATUS_PENDING,
            ]);

            $this->calculateTotals->execute($order);

            return $item;
        });
    }
}
