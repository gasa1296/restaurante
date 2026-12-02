<?php

namespace App\Services\Kds\Broadcasters;

use App\Contracts\Kds\KdsBroadcasterInterface;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Facades\Log;

class NullKdsBroadcaster implements KdsBroadcasterInterface
{
    public function broadcastOrderSent(Order $order, string $station): void
    {
        Log::info("KDS Broadcast: Order #{$order->id} sent to {$station} station.");
    }

    public function broadcastItemStatusUpdated(OrderItem $item): void
    {
        Log::info("KDS Broadcast: Item #{$item->id} updated to status {$item->kds_status}.");
    }
}
