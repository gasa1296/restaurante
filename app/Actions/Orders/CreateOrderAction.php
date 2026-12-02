<?php

namespace App\Actions\Orders;

use App\Models\CashShift;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CreateOrderAction
{
    /**
     * Create a new order and occupy the table if dine_in.
     */
    public function execute(
        User $waiter,
        string $type = Order::TYPE_DINE_IN,
        ?DiningTable $table = null,
        int $dinersCount = 1,
        ?int $customerId = null,
        ?string $notes = null
    ): Order {
        if ($type === Order::TYPE_DINE_IN && ! $table) {
            throw new InvalidArgumentException('Para pedidos en sala (dine_in) es obligatorio asignar una mesa.');
        }

        return DB::transaction(function () use ($waiter, $type, $table, $dinersCount, $customerId, $notes) {
            $openShift = CashShift::open()->latest()->first();

            $order = Order::create([
                'dining_table_id' => $table?->id,
                'user_id' => $waiter->id,
                'customer_id' => $customerId,
                'cash_shift_id' => $openShift?->id,
                'code' => 'ORD-'.date('Ymd').'-'.strtoupper(Str::random(5)),
                'type' => $type,
                'status' => Order::STATUS_ACTIVE,
                'diners_count' => max(1, $dinersCount),
                'subtotal' => 0.0,
                'tax' => 0.0,
                'discount' => 0.0,
                'tip' => 0.0,
                'total' => 0.0,
                'notes' => $notes,
                'opened_at' => now(),
            ]);

            if ($table) {
                $table->update(['status' => DiningTable::STATUS_OCCUPIED]);
            }

            return $order;
        });
    }
}
