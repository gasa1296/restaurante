<?php

namespace App\Actions\Orders;

use App\Contracts\Kds\KdsBroadcasterInterface;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Facades\DB;

class DispatchOrderToKdsAction
{
    public function __construct(
        protected KdsBroadcasterInterface $broadcaster
    ) {}

    /**
     * Dispatch all pending items in an order to their respective KDS stations.
     *
     * @return array{kitchen_count: int, bar_count: int}
     */
    public function execute(Order $order): array
    {
        return DB::transaction(function () use ($order) {
            $pendingItems = $order->items()
                ->where('kds_status', OrderItem::STATUS_PENDING)
                ->get();

            $kitchenCount = 0;
            $barCount = 0;

            foreach ($pendingItems as $item) {
                $item->update([
                    'kds_status' => OrderItem::STATUS_IN_PREPARATION,
                    'sent_to_kds_at' => now(),
                    'started_at' => now(),
                ]);

                if ($item->station === 'kitchen') {
                    $kitchenCount++;
                } elseif ($item->station === 'bar') {
                    $barCount++;
                }

                $this->broadcaster->broadcastItemStatusUpdated($item);
            }

            if ($kitchenCount > 0) {
                $this->broadcaster->broadcastOrderSent($order, 'kitchen');
            }

            if ($barCount > 0) {
                $this->broadcaster->broadcastOrderSent($order, 'bar');
            }

            return [
                'kitchen_count' => $kitchenCount,
                'bar_count' => $barCount,
            ];
        });
    }
}
