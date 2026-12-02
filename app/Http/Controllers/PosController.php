<?php

namespace App\Http\Controllers;

use App\Actions\Billing\ProcessPaymentAction;
use App\Actions\Orders\AddOrderItemAction;
use App\Actions\Orders\CalculateOrderTotalsAction;
use App\Actions\Orders\CreateOrderAction;
use App\Actions\Orders\DispatchOrderToKdsAction;
use App\Models\Area;
use App\Models\CashShift;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Prebill;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\Currency\ExchangeRateService;
use App\Services\Printing\PrintService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    public function index(Request $request): Response
    {
        $currencyService = app(ExchangeRateService::class);

        $areas = Area::with(['diningTables' => function ($q) {
            $q->orderBy('identifier');
        }])->orderBy('sort_order')->get()->map(function ($area) {
            return [
                'id' => $area->id,
                'name' => $area->name,
                'tables' => $area->diningTables->map(function ($table) {
                    $activeOrder = Order::where('dining_table_id', $table->id)
                        ->whereIn('status', [Order::STATUS_ACTIVE, Order::STATUS_BILLED])
                        ->with(['items.product', 'user', 'customer', 'prebills'])
                        ->latest()
                        ->first();

                    $hasReadyItems = $activeOrder
                        ? $activeOrder->items->where('kds_status', OrderItem::STATUS_READY)->isNotEmpty()
                        : false;

                    $readyItemsCount = $activeOrder
                        ? $activeOrder->items->where('kds_status', OrderItem::STATUS_READY)->count()
                        : 0;

                    return [
                        'id' => $table->id,
                        'identifier' => $table->identifier,
                        'capacity' => $table->capacity,
                        'status' => $table->status,
                        'position_x' => $table->position_x,
                        'position_y' => $table->position_y,
                        'has_ready_items' => $hasReadyItems,
                        'ready_items_count' => $readyItemsCount,
                        'active_order' => $activeOrder ? [
                            'id' => $activeOrder->id,
                            'code' => $activeOrder->code,
                            'status' => $activeOrder->status,
                            'diners_count' => $activeOrder->diners_count,
                            'subtotal' => $activeOrder->subtotal,
                            'tax' => $activeOrder->tax,
                            'total' => $activeOrder->total,
                            'waiter_name' => $activeOrder->user->name,
                            'customer_id' => $activeOrder->customer_id,
                            'customer_name' => $activeOrder->customer?->name,
                            'customer_identification' => $activeOrder->customer?->identification_number,
                            'customer_address' => $activeOrder->customer?->address,
                            'customer_phone' => $activeOrder->customer?->phone,
                            'opened_at' => $activeOrder->opened_at->toIso8601String(),
                            'prebills' => $activeOrder->prebills->map(fn ($pb) => [
                                'id' => $pb->id,
                                'code' => $pb->code,
                                'total' => (float) $pb->total,
                                'items_count' => (int) $pb->items_count,
                                'created_at' => $pb->created_at->format('H:i'),
                                'print_url' => route('pos.prebills.print', ['prebill' => $pb->id]),
                            ]),
                            'has_prebill' => $activeOrder->prebills->isNotEmpty(),
                            'latest_prebill' => $activeOrder->prebills->last() ? [
                                'id' => $activeOrder->prebills->last()->id,
                                'code' => $activeOrder->prebills->last()->code,
                                'total' => (float) $activeOrder->prebills->last()->total,
                                'print_url' => route('pos.prebills.print', ['prebill' => $activeOrder->prebills->last()->id]),
                            ] : null,
                            'items' => $activeOrder->items->map(fn ($item) => [
                                'id' => $item->id,
                                'product_id' => $item->product_id,
                                'product_name' => $item->product->name,
                                'quantity' => $item->quantity,
                                'unit_price' => (float) $item->unit_price,
                                'tax_rate' => (float) ($item->tax_rate ?? $item->product?->tax_rate ?? 16.0),
                                'tax' => (float) ($item->tax ?? round($item->subtotal * (($item->tax_rate ?? 16.0) / 100), 2)),
                                'subtotal' => (float) $item->subtotal,
                                'station' => $item->station,
                                'kds_status' => $item->kds_status,
                                'modifiers' => $item->modifiers,
                            ]),
                        ] : null,
                    ];
                }),
            ];
        });

        $categories = Category::with(['products' => function ($q) {
            $q->where('is_active', true)->orderBy('name');
        }])->orderBy('sort_order')->get()->map(function ($cat) {
            return [
                'id' => $cat->id,
                'name' => $cat->name,
                'station' => $cat->station,
                'color' => $cat->color,
                'products' => $cat->products->map(fn ($prod) => [
                    'id' => $prod->id,
                    'name' => $prod->name,
                    'sku' => $prod->sku,
                    'price' => (float) $prod->price,
                    'currency' => $prod->currency ?? 'VES',
                    'tax_rate' => $prod->getTaxRate(),
                    'unit_of_measure' => $prod->getUnitOfMeasure(),
                    'promotional_price' => $prod->promotional_price !== null ? (float) $prod->promotional_price : null,
                    'effective_price' => $prod->getPriceInCurrency('VES'),
                    'price_ves' => $prod->getPriceInCurrency('VES'),
                    'price_usd' => $prod->getPriceInCurrency('USD'),
                    'price_eur' => $prod->getPriceInCurrency('EUR'),
                    'is_on_promo' => $prod->hasActivePromotion(),
                    'available_from' => $prod->available_from,
                    'available_to' => $prod->available_to,
                    'is_available_now' => $prod->isAvailableNow(),
                    'station' => $prod->station,
                    'inventory_type' => $prod->inventory_type,
                    'available_stock' => $prod->getCurrentStock(),
                    'allow_notes' => $prod->allow_notes,
                ]),
            ];
        });

        $customers = Customer::orderBy('name')->get(['id', 'name', 'identification_number', 'phone', 'address']);
        $currentShift = CashShift::open()->latest()->first();
        $user = $request->user();

        return Inertia::render('Pos/Index', [
            'areas' => $areas,
            'categories' => $categories,
            'customers' => $customers,
            'has_open_shift' => $currentShift !== null,
            'exchange_rates' => $currencyService->getAllCurrentRates(),
            'base_currency' => $currencyService->getBaseCurrency(),
            'fiscal_issuer' => Setting::getFiscalIssuerData(),
            'print_settings' => [
                'invoice_print_method' => Setting::getInvoicePrintMethod(),
                'report_print_method' => Setting::getReportPrintMethod(),
            ],
            'print_document' => $request->session()->get('print_document'),
            'auth_user' => [
                'id' => $user?->id ?? 1,
                'name' => $user?->name ?? 'Personal POS',
                'role' => $user?->roles->pluck('name')->first() ?? 'waiter',
                'can_prebill' => $user ? $user->can('pos.print-prebill') : true,
                'can_charge' => $user ? $user->can('pos.charge-order') : true,
                'can_manage_cash' => $user ? $user->can('pos.open-close-cash') : true,
            ],
        ]);
    }

    public function createOrder(Request $request, CreateOrderAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'table_id' => 'required|exists:dining_tables,id',
            'diners_count' => 'required|integer|min:1',
            'customer_id' => 'nullable|exists:customers,id',
            'new_customer_name' => 'nullable|string|max:255',
            'new_customer_identification' => 'nullable|string|max:50',
            'new_customer_phone' => 'nullable|string|max:50',
            'new_customer_address' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ]);

        $customerId = $validated['customer_id'] ?? null;

        // If new customer details provided inline, register or find customer
        if (! $customerId && ! empty($validated['new_customer_name']) && ! empty($validated['new_customer_identification'])) {
            $customer = Customer::firstOrCreate(
                ['identification_number' => trim((string) $validated['new_customer_identification'])],
                [
                    'name' => trim((string) $validated['new_customer_name']),
                    'phone' => $validated['new_customer_phone'] ?? null,
                    'address' => $validated['new_customer_address'] ?? null,
                ]
            );
            $customerId = $customer->id;
        }

        $table = DiningTable::findOrFail($validated['table_id']);
        $user = $request->user() ?? User::first();

        $action->execute(
            waiter: $user,
            type: Order::TYPE_DINE_IN,
            table: $table,
            dinersCount: (int) $validated['diners_count'],
            customerId: $customerId,
            notes: $validated['notes'] ?? null
        );

        return back();
    }

    public function addItem(Request $request, Order $order, AddOrderItemAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1',
            'modifiers' => 'nullable|array',
        ]);

        $product = Product::findOrFail($validated['product_id']);

        $action->execute(
            $order,
            $product,
            (int) $validated['quantity'],
            $validated['modifiers'] ?? null
        );

        return back();
    }

    public function removeItem(Order $order, OrderItem $item): RedirectResponse
    {
        if ($item->order_id !== $order->id) {
            abort(403);
        }

        $item->delete();
        app(CalculateOrderTotalsAction::class)->execute($order);

        return back();
    }

    public function dispatchOrder(Order $order, DispatchOrderToKdsAction $action): RedirectResponse
    {
        $action->execute($order);

        return back();
    }

    public function prebill(Request $request, Order $order): RedirectResponse
    {
        if ($request->user() && ! $request->user()->can('pos.print-prebill')) {
            abort(403, 'No autorizado para emitir precuentas. Acción reservada al cajero y administradores.');
        }

        app(CalculateOrderTotalsAction::class)->execute($order);
        $order->refresh();
        $order->loadMissing('customer');

        // IMPORTANT: "tanto las cuentas como las precuentas se deben almacenar y tener un ID"
        // and "las precuentas no deben cambiar el status de la mesa u orden".
        $itemsSnapshot = $order->items()->with('product')->get()->map(function ($item) {
            $rate = (float) ($item->tax_rate ?? $item->product?->tax_rate ?? 16.0);

            return [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'sku' => $item->product?->sku ?? 'ITEM',
                'name' => $item->product->name,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'tax_rate' => $rate,
                'tax_code' => Invoice::resolveTaxCode($rate),
                'tax' => (float) ($item->tax ?? round($item->subtotal * ($rate / 100), 2)),
                'subtotal' => (float) $item->subtotal,
                'modifiers' => $item->modifiers,
            ];
        })->toArray();

        $customer = $order->customer;
        $customerName = trim((string) ($request->input('customer_name') ?? $customer?->name ?? 'Consumidor Final'));
        $customerIdentification = trim((string) ($request->input('customer_identification') ?? $customer?->identification_number ?? 'V-00000000'));
        $customerAddress = trim((string) ($request->input('customer_address') ?? $customer?->address ?? 'Caracas, Distrito Capital'));
        $customerPhone = trim((string) ($request->input('customer_phone') ?? $customer?->phone ?? 'N/A'));

        $prebill = Prebill::create([
            'code' => 'PRE-'.date('Ymd').'-'.strtoupper(Str::random(6)),
            'order_id' => $order->id,
            'user_id' => $request->user()?->id,
            'customer_id' => $order->customer_id,
            'customer_name' => $customerName,
            'customer_identification' => $customerIdentification,
            'customer_address' => $customerAddress,
            'customer_phone' => $customerPhone,
            'subtotal' => (float) $order->subtotal,
            'discount' => (float) ($order->discount ?? 0),
            'tax' => (float) $order->tax,
            'tip' => (float) ($order->tip ?? 0),
            'total' => (float) $order->total,
            'items_count' => (int) $order->items()->sum('quantity'),
            'snapshot' => $itemsSnapshot,
        ]);

        $printData = app(PrintService::class)->getPrebillPrintData($prebill);

        return back()
            ->with('success', "Precuenta #{$prebill->id} ({$prebill->code}) generada exitosamente.")
            ->with('print_document', $printData);
    }

    public function printPrebill(Request $request, Prebill $prebill, PrintService $printService): HttpResponse
    {
        if ($request->user() && ! $request->user()->can('pos.print-prebill')) {
            abort(403, 'No autorizado para imprimir precuentas.');
        }

        return $printService->renderPrebill($prebill);
    }

    public function deliverItem(Order $order, OrderItem $item): RedirectResponse
    {
        if ($item->order_id !== $order->id) {
            abort(403);
        }

        $item->update([
            'kds_status' => OrderItem::STATUS_DELIVERED,
            'delivered_at' => now(),
        ]);

        return back()->with('success', "Platillo {$item->product->name} marcado como entregado.");
    }

    public function deliverAllReadyItems(Order $order): RedirectResponse
    {
        $order->items()
            ->where('kds_status', OrderItem::STATUS_READY)
            ->update([
                'kds_status' => OrderItem::STATUS_DELIVERED,
                'delivered_at' => now(),
            ]);

        return back()->with('success', 'Todos los platillos listos fueron marcados como entregados.');
    }

    public function storeCustomer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'identification_number' => 'required|string|max:50',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:255',
        ]);

        $customer = Customer::firstOrCreate(
            ['identification_number' => trim($validated['identification_number'])],
            [
                'name' => trim($validated['name']),
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'address' => $validated['address'] ?? null,
            ]
        );

        return response()->json([
            'success' => true,
            'customer' => $customer,
        ]);
    }

    public function charge(Request $request, Order $order, ProcessPaymentAction $action): RedirectResponse
    {
        if ($request->user() && ! $request->user()->can('pos.charge-order')) {
            abort(403, 'No autorizado para facturar y cobrar órdenes. Acción reservada al cajero y administradores.');
        }

        $validated = $request->validate([
            'payment_method' => 'required|string',
            'received_amount' => 'nullable|numeric|min:0',
            'received_usd' => 'nullable|numeric|min:0',
            'received_eur' => 'nullable|numeric|min:0',
            'last4' => 'nullable|string',
            'reference' => 'nullable|string',
            'operation_id' => 'nullable|string',
            'customer_id' => 'nullable|exists:customers,id',
            'customer_name' => 'nullable|string|max:255',
            'customer_identification' => 'nullable|string|max:50',
            'customer_address' => 'nullable|string|max:255',
            'customer_phone' => 'nullable|string|max:50',
            'payments' => 'nullable|array',
            'payments.*.method' => 'required_with:payments|string',
            'payments.*.amount' => 'required_with:payments|numeric|min:0.01',
            'payments.*.received_amount' => 'nullable|numeric|min:0',
            'payments.*.received_usd' => 'nullable|numeric|min:0',
            'payments.*.received_eur' => 'nullable|numeric|min:0',
            'payments.*.reference' => 'nullable|string',
            'payments.*.operation_id' => 'nullable|string',
            'payments.*.last4' => 'nullable|string',
        ]);

        $cashier = $request->user() ?? User::first();
        $ref = $validated['operation_id'] ?? $validated['reference'] ?? null;
        $paymentMethod = $validated['payment_method'];

        if ($paymentMethod === 'split' || ! empty($validated['payments'])) {
            $paymentMethod = Invoice::METHOD_SPLIT;
        }

        $receivedAmount = $validated['received_amount'] ?? null;
        if ($receivedAmount === null && ! empty($validated['payments'])) {
            $totalRec = 0.0;
            foreach ($validated['payments'] as $p) {
                $totalRec += (float) ($p['received_amount'] ?? $p['amount'] ?? 0);
            }
            $receivedAmount = $totalRec;
        }

        $invoice = $action->execute(
            order: $order,
            paymentMethod: $paymentMethod,
            amount: (float) $order->total,
            cashier: $cashier,
            payload: [
                'received_amount' => (float) ($receivedAmount ?? $order->total),
                'received_usd' => isset($validated['received_usd']) ? (float) $validated['received_usd'] : null,
                'received_eur' => isset($validated['received_eur']) ? (float) $validated['received_eur'] : null,
                'last4' => $validated['last4'] ?? null,
                'reference' => $ref,
                'operation_id' => $ref,
                'customer_name' => $validated['customer_name'] ?? null,
                'customer_identification' => $validated['customer_identification'] ?? null,
                'customer_address' => $validated['customer_address'] ?? null,
                'customer_phone' => $validated['customer_phone'] ?? null,
                'payments' => $validated['payments'] ?? null,
            ],
            customerId: $validated['customer_id'] ?? null
        );

        $printData = app(PrintService::class)->getInvoicePrintData($invoice);

        return back()
            ->with('success', "Factura #{$invoice->invoice_number} emitida exitosamente.")
            ->with('print_document', $printData);
    }

    public function printInvoice(Request $request, Invoice $invoice, PrintService $printService): HttpResponse
    {
        if ($request->user() && ! $request->user()->can('pos.charge-order')) {
            abort(403, 'No autorizado para imprimir facturas.');
        }

        return $printService->renderInvoice($invoice);
    }

    public function verifyPin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pin' => 'required|string',
        ]);

        $pin = (string) $validated['pin'];
        $currentUser = $request->user();

        // 1. Check if current user PIN matches
        $valid = $currentUser && ! empty($currentUser->pin_code) && $currentUser->pin_code === $pin;

        // 2. Allow supervisor/admin/manager PIN to authorize table access
        if (! $valid) {
            $valid = User::whereHas('roles', function ($q) {
                $q->whereIn('name', ['admin', 'manager']);
            })->where('pin_code', $pin)->exists();
        }

        return response()->json([
            'valid' => $valid,
            'message' => $valid ? 'PIN autorizado.' : 'Código PIN incorrecto.',
        ]);
    }
}
