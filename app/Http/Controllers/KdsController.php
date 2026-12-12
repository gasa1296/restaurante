<?php

namespace App\Http\Controllers;

use App\Contracts\Kds\KdsBroadcasterInterface;
use App\Http\Requests\Kds\UpdateKdsItemStatusRequest;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KdsController extends Controller
{
    public function __construct(
        protected KdsBroadcasterInterface $broadcaster
    ) {}

    public function kitchen(Request $request): Response
    {
        return $this->renderKdsStation($request, Product::STATION_KITCHEN, 'Kds/Kitchen');
    }

    public function bar(Request $request): Response
    {
        return $this->renderKdsStation($request, Product::STATION_BAR, 'Kds/Bar');
    }

    protected function renderKdsStation(Request $request, string $station, string $component): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active, 403);
        $user->loadMissing('roles');

        $orders = Order::whereIn('status', [Order::STATUS_ACTIVE, Order::STATUS_BILLED])
            ->whereHas('items', function ($q) use ($station): void {
                $q->where('station', $station)
                    ->whereIn('kds_status', [OrderItem::STATUS_IN_PREPARATION, OrderItem::STATUS_PENDING]);
            })
            ->with([
                'items' => function ($q) use ($station): void {
                    $q->where('station', $station)->with('product');
                },
                'diningTable.area',
                'user',
            ])
            ->orderBy('opened_at')
            ->get()
            ->map(function (Order $order): array {
                $table = $order->diningTable;
                $area = $table?->area;
                $waiter = $order->user;

                return [
                    'id' => $order->id,
                    'code' => $order->code,
                    'table' => $table !== null ? $table->identifier : 'Para Llevar',
                    'area' => $area !== null ? $area->name : 'Mostrador',
                    'waiter' => $waiter !== null ? $waiter->name : 'Personal POS',
                    'opened_at' => $order->opened_at->toIso8601String(),
                    'elapsed_minutes' => (int) round($order->opened_at->diffInMinutes(now())),
                    'items' => $order->items->map(function (OrderItem $item): array {
                        $product = $item->product;

                        return [
                            'id' => $item->id,
                            'name' => $product !== null ? $product->name : 'Producto',
                            'quantity' => (int) $item->quantity,
                            'modifiers' => $item->modifiers,
                            'kds_status' => $item->kds_status,
                            'sent_at' => $item->sent_to_kds_at?->toIso8601String(),
                        ];
                    })->values()->all(),
                ];
            })->values()->all();

        $isSupervisor = $user->hasRole(['admin', 'manager']);

        return Inertia::render($component, [
            'station' => $station,
            'orders' => $orders,
            'permissions' => [
                'can_view_kitchen' => $isSupervisor || $user->can('kds.view-kitchen'),
                'can_view_bar' => $isSupervisor || $user->can('kds.view-bar'),
                'can_view_pos' => $isSupervisor || $user->can('pos.view-tables'),
                'can_access_admin' => $isSupervisor,
            ],
        ]);
    }

    public function updateItemStatus(UpdateKdsItemStatusRequest $request, OrderItem $item): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $item->loadMissing('order');
        abort_unless(
            $item->order !== null && in_array($item->order->status, [Order::STATUS_ACTIVE, Order::STATUS_BILLED], true),
            403,
            'No se puede cambiar el estado de ítems de una orden cerrada o cancelada.'
        );

        $this->authorizeStation($user, $item->station);

        $validated = $request->validated();
        $status = (string) $validated['status'];

        $item->update([
            'kds_status' => $status,
            'ready_at' => $status === OrderItem::STATUS_READY ? now() : $item->ready_at,
            'delivered_at' => $status === OrderItem::STATUS_DELIVERED ? now() : $item->delivered_at,
        ]);

        $this->broadcaster->broadcastItemStatusUpdated($item);

        return back();
    }

    public function bumpOrder(Request $request, Order $order, string $station): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active && $user->can('kds.update-status'), 403);

        abort_unless(
            in_array($order->status, [Order::STATUS_ACTIVE, Order::STATUS_BILLED], true),
            403,
            'No se pueden marcar como listos ítems de una orden cerrada o cancelada.'
        );

        $this->authorizeStation($user, $station);

        $items = $order->items()
            ->where('station', $station)
            ->whereIn('kds_status', [OrderItem::STATUS_IN_PREPARATION, OrderItem::STATUS_PENDING])
            ->get();

        $now = now();
        foreach ($items as $item) {
            $item->update([
                'kds_status' => OrderItem::STATUS_READY,
                'ready_at' => $now,
            ]);
            $this->broadcaster->broadcastItemStatusUpdated($item);
        }

        return back();
    }

    protected function authorizeStation(User $user, string $station): void
    {
        if ($user->hasRole(['admin', 'manager'])) {
            return;
        }

        $requiredPermission = match ($station) {
            Product::STATION_KITCHEN => 'kds.view-kitchen',
            Product::STATION_BAR => 'kds.view-bar',
            default => null,
        };

        abort_unless(
            $requiredPermission !== null && $user->can($requiredPermission),
            403,
            "No autorizado para operar la estación [{$station}]."
        );
    }
}
