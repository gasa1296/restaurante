<?php

namespace App\Contracts\Kds;

use App\Models\Order;
use App\Models\OrderItem;

interface KdsBroadcasterInterface
{
    public function broadcastOrderSent(Order $order, string $station): void;

    public function broadcastItemStatusUpdated(OrderItem $item): void;
}
