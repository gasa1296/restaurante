<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KdsController extends Controller
{
    public function kitchen(): Response
    {
        return $this->renderKdsStation('kitchen', 'Kds/Kitchen');
    }

    public function bar(): Response
    {
        return $this->renderKdsStation('bar', 'Kds/Bar');
    }

    protected function renderKdsStation(string $station, string $component): Response
    {
        $orders = Order::whereIn('status', [Order::STATUS_ACTIVE, Order::STATUS_BILLED])
            ->whereHas('items', function ($q) use ($station) {
                $q->where('station', $station)
                    ->whereIn('kds_status', [OrderItem::STATUS_IN_PREPARATION, OrderItem::STATUS_PENDING]);
            })
            ->with(['items' => function ($q) use ($station) {
                $q->where('station', $station)
                    ->with('product');
            }, 'diningTable.area', 'user'])
            ->orderBy('opened_at')
            ->get()
            ->map(function ($order) {
                return [
                    'id' => $order->id,
                    'code' => $order->code,
                    'table' => $order->diningTable ? $order->diningTable->identifier : 'Para Llevar',
                    'area' => $order->diningTable?->area?->name ?? 'Mostrador',
                    'waiter' => $order->user->name,
                    'opened_at' => $order->opened_at->toIso8601String(),
                    'elapsed_minutes' => (int) round($order->opened_at->diffInMinutes(now())),
                    'items' => $order->items->map(fn ($item) => [
                        'id' => $item->id,
                        'name' => $item->product->name,
                        'quantity' => $item->quantity,
                        'modifiers' => $item->modifiers,
                        'kds_status' => $item->kds_status,
                        'sent_at' => $item->sent_to_kds_at?->toIso8601String(),
                    ]),
                ];
            });

        return Inertia::render($component, [
            'station' => $station,
            'orders' => $orders,
        ]);
    }

    public function updateItemStatus(Request $request, OrderItem $item): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,in_preparation,ready,delivered',
        ]);

        $item->update([
            'kds_status' => $validated['status'],
            'ready_at' => $validated['status'] === OrderItem::STATUS_READY ? now() : $item->ready_at,
            'delivered_at' => $validated['status'] === OrderItem::STATUS_DELIVERED ? now() : $item->delivered_at,
        ]);

        return back();
    }

    public function bumpOrder(Order $order, string $station): RedirectResponse
    {
        $order->items()
            ->where('station', $station)
            ->whereIn('kds_status', [OrderItem::STATUS_IN_PREPARATION, OrderItem::STATUS_PENDING])
            ->update([
                'kds_status' => OrderItem::STATUS_READY,
                'ready_at' => now(),
            ]);

        return back();
    }
}
