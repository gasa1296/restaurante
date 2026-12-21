<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveOrderRequest;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Order::class);

        $search = trim((string) $request->string('search', ''));
        $status = (string) $request->string('status', '');
        $type = (string) $request->string('type', '');
        $diningTableId = $request->filled('dining_table_id') ? (int) $request->integer('dining_table_id') : null;
        $sort = (string) $request->string('sort', 'opened_at');
        $direction = strtolower((string) $request->string('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        $perPage = (int) $request->integer('per_page', 15);
        $safePerPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : 15;

        $allowedSorts = ['code', 'items_count', 'total', 'opened_at', 'closed_at'];
        $sortColumn = in_array($sort, $allowedSorts, true) ? $sort : 'opened_at';

        $query = Order::query()
            ->with(['diningTable', 'user', 'customer'])
            ->withCount(['items', 'prebills']);

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($type !== '') {
            $query->where('type', $type);
        }

        if ($diningTableId !== null && $diningTableId > 0) {
            $query->where('dining_table_id', $diningTableId);
        }

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhereHas('diningTable', fn (Builder $tq) => $tq->where('identifier', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn (Builder $uq) => $uq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('customer', fn (Builder $cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        $user = $request->user();

        $orders = $query
            ->orderBy($sortColumn, $direction)
            ->paginate($safePerPage)
            ->withQueryString()
            ->through(fn (Order $order): array => [
                'id' => $order->id,
                'code' => $order->code,
                'table_identifier' => $order->diningTable->identifier ?? 'Sin mesa',
                'waiter_name' => $order->user->name ?? 'Sistema',
                'customer_name' => $order->customer->name ?? 'Consumidor Final',
                'type' => $order->type,
                'status' => $order->status,
                'items_count' => (int) ($order->getAttribute('items_count') ?? 0),
                'prebills_count' => (int) ($order->getAttribute('prebills_count') ?? 0),
                'total' => round((float) $order->total, 2),
                'opened_at' => $order->opened_at->format('d/m/Y H:i'),
                'closed_at' => $order->closed_at?->format('d/m/Y H:i'),
                'can_edit' => $order->status !== Order::STATUS_PAID && (bool) $user?->can('update', $order),
            ]);

        return Inertia::render('Admin/Orders/Index', [
            'orders' => $orders,
            'tables' => DiningTable::query()->orderBy('identifier')->get(['id', 'identifier']),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'type' => $type,
                'dining_table_id' => $diningTableId ? (string) $diningTableId : '',
                'sort' => $sortColumn,
                'direction' => $direction,
                'per_page' => $safePerPage,
            ],
            'can_create' => (bool) $user?->can('create', Order::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Order::class);

        return Inertia::render('Admin/Orders/Form', [
            'order' => null,
            'tables' => DiningTable::query()->orderBy('identifier')->get(['id', 'identifier']),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'identification_number']),
            'can_delete' => false,
        ]);
    }

    public function store(SaveOrderRequest $request): RedirectResponse
    {
        Gate::authorize('create', Order::class);

        $data = $request->validated();

        Order::create([
            ...$data,
            'code' => 'ORD-'.date('Ymd').'-'.strtoupper(Str::random(5)),
            'subtotal' => 0.0,
            'tax' => 0.0,
            'discount' => 0.0,
            'tip' => 0.0,
            'total' => 0.0,
            'opened_at' => now(),
        ]);

        return redirect()
            ->route('admin.orders.index')
            ->with('success', 'Comanda creada correctamente.');
    }

    public function edit(Request $request, Order $order): Response
    {
        Gate::authorize('update', $order);

        return Inertia::render('Admin/Orders/Form', [
            'order' => [
                'id' => $order->id,
                'code' => $order->code,
                'dining_table_id' => $order->dining_table_id,
                'user_id' => $order->user_id,
                'customer_id' => $order->customer_id,
                'type' => $order->type,
                'status' => $order->status,
                'diners_count' => $order->diners_count,
                'total' => round((float) $order->total, 2),
                'opened_at' => $order->opened_at->format('d/m/Y H:i'),
                'closed_at' => $order->closed_at?->format('Y-m-d\TH:i'),
                'notes' => $order->notes,
            ],
            'tables' => DiningTable::query()->orderBy('identifier')->get(['id', 'identifier']),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'identification_number']),
            'can_delete' => (bool) $request->user()?->can('delete', $order),
        ]);
    }

    public function update(SaveOrderRequest $request, Order $order): RedirectResponse
    {
        Gate::authorize('update', $order);

        $order->update($request->validated());

        return redirect()
            ->route('admin.orders.index')
            ->with('success', 'Comanda actualizada correctamente.');
    }

    public function destroy(Order $order): RedirectResponse
    {
        Gate::authorize('delete', $order);

        $order->delete();

        return redirect()
            ->route('admin.orders.index')
            ->with('success', 'Comanda eliminada correctamente.');
    }
}
