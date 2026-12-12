<?php

namespace App\Http\Controllers;

use App\Actions\Billing\ProcessPaymentAction;
use App\Actions\Orders\AddOrderItemAction;
use App\Actions\Orders\CalculateOrderTotalsAction;
use App\Actions\Orders\CreateOrderAction;
use App\Actions\Orders\DispatchOrderToKdsAction;
use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Http\Requests\Pos\AddOrderItemRequest;
use App\Http\Requests\Pos\ChargeOrderRequest;
use App\Http\Requests\Pos\CreateOrderRequest;
use App\Http\Requests\Pos\StoreCustomerRequest;
use App\Http\Requests\Pos\VerifyPinRequest;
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
use App\Services\Billing\FiscalDocumentService;
use App\Services\Billing\PaymentGatewayRegistry;
use App\Services\Billing\TaxCalculationService;
use App\Services\Currency\ExchangeRateService;
use App\Services\Printing\PrintService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class PosController extends Controller
{
    public function __construct(
        protected ExchangeRateService $currencyService,
        protected PrintService $printService,
        protected CalculateOrderTotalsAction $calculateOrderTotals,
        protected FiscalDocumentService $fiscalDocumentService,
        protected PaymentGatewayRegistry $gatewayRegistry,
        protected TaxCalculationService $taxService
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active, 403);
        $user->loadMissing('roles');

        $areas = Area::with([
            'diningTables' => function ($query): void {
                $query->orderBy('identifier')->with([
                    'activeOrders' => function ($orderQuery): void {
                        $orderQuery->with(['items.product', 'user', 'customer', 'prebills']);
                    },
                ]);
            },
        ])->orderBy('sort_order')->get()->map(function (Area $area): array {
            return [
                'id' => $area->id,
                'name' => $area->name,
                'tables' => $area->diningTables->map(function (DiningTable $table): array {
                    $activeOrder = $table->activeOrders->first();

                    $hasReadyItems = $activeOrder !== null
                        && $activeOrder->items->where('kds_status', OrderItem::STATUS_READY)->isNotEmpty();

                    $readyItemsCount = $activeOrder !== null
                        ? $activeOrder->items->where('kds_status', OrderItem::STATUS_READY)->count()
                        : 0;

                    $latestPrebill = $activeOrder?->prebills->last();

                    return [
                        'id' => $table->id,
                        'identifier' => $table->identifier,
                        'capacity' => $table->capacity,
                        'status' => $table->status,
                        'position_x' => $table->position_x,
                        'position_y' => $table->position_y,
                        'has_ready_items' => $hasReadyItems,
                        'ready_items_count' => $readyItemsCount,
                        'active_order' => $activeOrder !== null ? [
                            'id' => $activeOrder->id,
                            'code' => $activeOrder->code,
                            'status' => $activeOrder->status,
                            'diners_count' => $activeOrder->diners_count,
                            'subtotal' => (float) $activeOrder->subtotal,
                            'tax' => (float) $activeOrder->tax,
                            'total' => (float) $activeOrder->total,
                            'waiter_name' => $activeOrder->user !== null ? $activeOrder->user->name : 'Personal POS',
                            'customer_id' => $activeOrder->customer_id,
                            'customer_name' => $activeOrder->customer?->name,
                            'customer_identification' => $activeOrder->customer?->identification_number,
                            'customer_address' => $activeOrder->customer?->address,
                            'customer_phone' => $activeOrder->customer?->phone,
                            'opened_at' => $activeOrder->opened_at->toIso8601String(),
                            'prebills' => $activeOrder->prebills->map(fn (Prebill $pb): array => [
                                'id' => $pb->id,
                                'code' => $pb->code,
                                'total' => (float) $pb->total,
                                'items_count' => (int) $pb->items_count,
                                'created_at' => $pb->created_at?->format('H:i') ?? '',
                                'print_url' => route('pos.prebills.print', ['prebill' => $pb->id]),
                            ])->values()->all(),
                            'has_prebill' => $activeOrder->prebills->isNotEmpty(),
                            'latest_prebill' => $latestPrebill !== null ? [
                                'id' => $latestPrebill->id,
                                'code' => $latestPrebill->code,
                                'total' => (float) $latestPrebill->total,
                                'print_url' => route('pos.prebills.print', ['prebill' => $latestPrebill->id]),
                            ] : null,
                            'items' => $activeOrder->items->map(function (OrderItem $item): array {
                                $product = $item->product;
                                $rate = (float) ($item->tax_rate ?? ($product !== null ? $product->tax_rate : 16.0));
                                $subtotal = (float) $item->subtotal;
                                $extracted = $this->taxService->extractIncludedTax($subtotal, $rate);

                                return [
                                    'id' => $item->id,
                                    'product_id' => $item->product_id,
                                    'product_name' => $product !== null ? $product->name : 'Producto',
                                    'quantity' => (int) $item->quantity,
                                    'unit_price' => (float) $item->unit_price,
                                    'tax_rate' => $rate,
                                    'tax' => $item->tax !== null ? (float) $item->tax : $extracted['tax'],
                                    'subtotal' => $subtotal,
                                    'station' => $item->station,
                                    'kds_status' => $item->kds_status,
                                    'modifiers' => $item->modifiers,
                                ];
                            })->values()->all(),
                        ] : null,
                    ];
                })->values()->all(),
            ];
        })->values()->all();

        $categories = Category::with([
            'products' => function ($query): void {
                $query->where('is_active', true)
                    ->with(['recipes.ingredient.recipes.ingredient'])
                    ->orderBy('name');
            },
        ])->orderBy('sort_order')->get()->map(function (Category $cat): array {
            return [
                'id' => $cat->id,
                'name' => $cat->name,
                'station' => $cat->station,
                'color' => $cat->color,
                'products' => $cat->products->map(fn (Product $prod): array => [
                    'id' => $prod->id,
                    'name' => $prod->name,
                    'sku' => $prod->sku,
                    'price' => (float) $prod->price,
                    'currency' => $prod->currency ?: 'VES',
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
                ])->values()->all(),
            ];
        })->values()->all();

        $customers = Customer::query()
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name', 'identification_number', 'phone', 'address']);

        $currentShift = CashShift::open()->latest('id')->first();

        $paymentMethods = array_values(array_map(
            fn (PaymentGatewayStrategyInterface $strategy): array => [
                'key' => $strategy->getKey(),
                'label' => $strategy->getLabel(),
                'requires_reference' => $strategy->requiresReference(),
                'is_foreign_currency' => $strategy->isForeignCurrency(),
                'affects_local_cash_drawer' => $strategy->affectsLocalCashDrawer(),
                'currency' => $strategy->getCurrency(),
            ],
            $this->gatewayRegistry->all()
        ));

        return Inertia::render('Pos/Index', [
            'areas' => $areas,
            'categories' => $categories,
            'customers' => $customers,
            'has_open_shift' => $currentShift !== null,
            'exchange_rates' => $this->currencyService->getAllCurrentRates(),
            'base_currency' => $this->currencyService->getBaseCurrency(),
            'fiscal_issuer' => Setting::getFiscalIssuerData(),
            'payment_methods' => $paymentMethods,
            'print_settings' => [
                'invoice_print_method' => Setting::getInvoicePrintMethod(),
                'report_print_method' => Setting::getReportPrintMethod(),
            ],
            'print_document' => $request->session()->get('print_document'),
            'auth_user' => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->roles->pluck('name')->first() ?? 'waiter',
                'can_prebill' => $user->can('pos.print-prebill'),
                'can_charge' => $user->can('pos.charge-order'),
                'can_manage_cash' => $user->can('pos.open-close-cash'),
                'can_modify_sent_order' => $user->can('pos.modify-sent-order'),
                'can_access_admin' => $user->hasRole(['admin', 'manager']),
                'can_view_kitchen' => $user->hasRole(['admin', 'manager']) || $user->can('kds.view-kitchen'),
                'can_view_bar' => $user->hasRole(['admin', 'manager']) || $user->can('kds.view-bar'),
            ],
        ]);
    }

    public function createOrder(CreateOrderRequest $request, CreateOrderAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validated();
        $customerId = isset($validated['customer_id']) ? (int) $validated['customer_id'] : null;

        if ($customerId === null && ! empty($validated['new_customer_name']) && ! empty($validated['new_customer_identification'])) {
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

        $table = DiningTable::findOrFail((int) $validated['table_id']);

        try {
            $action->execute(
                waiter: $user,
                type: Order::TYPE_DINE_IN,
                table: $table,
                dinersCount: (int) $validated['diners_count'],
                customerId: $customerId,
                notes: $validated['notes'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['table_id' => $e->getMessage()]);
        }

        return back();
    }

    public function addItem(AddOrderItemRequest $request, Order $order, AddOrderItemAction $action): RedirectResponse
    {
        $validated = $request->validated();
        $product = Product::findOrFail((int) $validated['product_id']);

        try {
            $action->execute(
                $order,
                $product,
                (int) $validated['quantity'],
                $validated['modifiers'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['product_id' => $e->getMessage()]);
        }

        return back();
    }

    public function removeItem(Request $request, Order $order, OrderItem $item): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active, 403);

        if ($item->order_id !== $order->id) {
            abort(403, 'El ítem no pertenece a la orden especificada.');
        }

        if (! in_array($order->status, [Order::STATUS_ACTIVE, Order::STATUS_BILLED], true)) {
            abort(403, 'No se pueden eliminar ítems de una orden cerrada o cancelada.');
        }

        if ($item->kds_status !== OrderItem::STATUS_PENDING && ! $user->can('pos.modify-sent-order')) {
            abort(403, 'No autorizado para eliminar ítems ya enviados a cocina o barra.');
        }

        $item->delete();
        $this->calculateOrderTotals->execute($order);

        return back();
    }

    public function dispatchOrder(Request $request, Order $order, DispatchOrderToKdsAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active && $user->can('pos.create-order'), 403);

        if (! in_array($order->status, [Order::STATUS_ACTIVE, Order::STATUS_BILLED], true)) {
            abort(403, 'No se pueden enviar a cocina ítems de una orden cerrada o cancelada.');
        }

        $action->execute($order);

        return back();
    }

    public function prebill(Request $request, Order $order): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            $user instanceof User && $user->is_active && $user->can('pos.print-prebill'),
            403,
            'No autorizado para emitir precuentas. Acción reservada al cajero y administradores.'
        );

        if (! in_array($order->status, [Order::STATUS_ACTIVE, Order::STATUS_BILLED], true)) {
            abort(403, 'No se puede emitir una precuenta de una orden cerrada o cancelada.');
        }

        if (! $order->items()->exists()) {
            return back()->withErrors(['prebill' => 'No se puede emitir una precuenta de una orden sin productos.']);
        }

        $order = $this->calculateOrderTotals->execute($order);
        $order->loadMissing(['customer', 'items.product']);

        // Prebills are persisted with an ID and do NOT alter the order or dining table status.
        $itemsSnapshot = $this->fiscalDocumentService->buildItemsSummary($order);
        $customer = $order->customer;

        $customerName = trim((string) ($request->input('customer_name') ?? ($customer !== null ? $customer->name : null) ?? 'Consumidor Final'));
        $customerIdentification = trim((string) ($request->input('customer_identification') ?? ($customer !== null ? $customer->identification_number : null) ?? 'V-00000000'));
        $customerAddress = trim((string) ($request->input('customer_address') ?? ($customer !== null ? $customer->address : null) ?? 'Caracas, Distrito Capital'));
        $customerPhone = trim((string) ($request->input('customer_phone') ?? ($customer !== null ? $customer->phone : null) ?? 'N/A'));

        $prebill = Prebill::create([
            'code' => 'PRE-'.date('Ymd').'-'.strtoupper(Str::random(6)),
            'order_id' => $order->id,
            'user_id' => $user->id,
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
            'items_count' => (int) $order->items->sum('quantity'),
            'snapshot' => $itemsSnapshot,
        ]);

        $printData = $this->printService->getPrebillPrintData($prebill);

        return back()
            ->with('success', "Precuenta #{$prebill->id} ({$prebill->code}) generada exitosamente.")
            ->with('print_document', $printData);
    }

    public function printPrebill(Request $request, Prebill $prebill): HttpResponse
    {
        $user = $request->user();
        abort_unless(
            $user instanceof User && $user->is_active && $user->can('pos.print-prebill'),
            403,
            'No autorizado para imprimir precuentas.'
        );

        return $this->printService->renderPrebill($prebill);
    }

    public function deliverItem(Request $request, Order $order, OrderItem $item): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active && $user->can('pos.view-tables'), 403);

        if ($item->order_id !== $order->id) {
            abort(403, 'El ítem no pertenece a la orden especificada.');
        }

        if (! in_array($order->status, [Order::STATUS_ACTIVE, Order::STATUS_BILLED], true)) {
            abort(403, 'No se pueden entregar ítems de una orden cerrada o cancelada.');
        }

        $item->loadMissing('product');

        $item->update([
            'kds_status' => OrderItem::STATUS_DELIVERED,
            'delivered_at' => now(),
        ]);

        $product = $item->product;
        $productName = $product !== null ? $product->name : 'Platillo';

        return back()->with('success', "Platillo {$productName} marcado como entregado.");
    }

    public function deliverAllReadyItems(Request $request, Order $order): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active && $user->can('pos.view-tables'), 403);

        if (! in_array($order->status, [Order::STATUS_ACTIVE, Order::STATUS_BILLED], true)) {
            abort(403, 'No se pueden entregar ítems de una orden cerrada o cancelada.');
        }

        $order->items()
            ->where('kds_status', OrderItem::STATUS_READY)
            ->update([
                'kds_status' => OrderItem::STATUS_DELIVERED,
                'delivered_at' => now(),
            ]);

        return back()->with('success', 'Todos los platillos listos fueron marcados como entregados.');
    }

    public function searchCustomers(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active && $user->can('pos.view-tables'), 403);

        $search = trim((string) $request->query('q', ''));
        $query = Customer::query()->orderBy('name')->limit(20);

        if ($search !== '') {
            $escaped = str_replace(['%', '_'], ['\\%', '\\_'], $search);
            $query->where(function ($q) use ($escaped): void {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('identification_number', 'like', "%{$escaped}%")
                    ->orWhere('phone', 'like', "%{$escaped}%");
            });
        }

        return response()->json([
            'customers' => $query->get(['id', 'name', 'identification_number', 'phone', 'address']),
        ]);
    }

    public function storeCustomer(StoreCustomerRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $customer = Customer::firstOrCreate(
            ['identification_number' => trim((string) $validated['identification_number'])],
            [
                'name' => trim((string) $validated['name']),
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

    public function charge(ChargeOrderRequest $request, Order $order, ProcessPaymentAction $action): RedirectResponse
    {
        $cashier = $request->user();
        abort_unless($cashier instanceof User, 403);

        $validated = $request->validated();
        $ref = $validated['operation_id'] ?? $validated['reference'] ?? null;
        $paymentMethod = (string) $validated['payment_method'];

        if ($paymentMethod === Invoice::METHOD_SPLIT || ! empty($validated['payments'])) {
            $paymentMethod = Invoice::METHOD_SPLIT;
        }

        $receivedAmount = isset($validated['received_amount']) ? (float) $validated['received_amount'] : null;
        if ($receivedAmount === null && ! empty($validated['payments']) && is_array($validated['payments'])) {
            $totalRec = 0.0;
            foreach ($validated['payments'] as $payment) {
                $totalRec += (float) ($payment['received_amount'] ?? $payment['amount'] ?? 0);
            }
            $receivedAmount = $totalRec;
        }

        $payload = [
            'received_amount' => $receivedAmount,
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
        ];

        if (array_key_exists('tip', $validated) && $validated['tip'] !== null) {
            $payload['tip'] = (float) $validated['tip'];
        }

        if (array_key_exists('discount', $validated) && $validated['discount'] !== null) {
            $payload['discount'] = (float) $validated['discount'];
        }

        try {
            $invoice = $action->execute(
                order: $order,
                paymentMethod: $paymentMethod,
                amount: (float) $order->total,
                cashier: $cashier,
                payload: $payload,
                customerId: isset($validated['customer_id']) ? (int) $validated['customer_id'] : null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        $printData = $this->printService->getInvoicePrintData($invoice);

        return back()
            ->with('success', "Factura #{$invoice->invoice_number} emitida exitosamente.")
            ->with('print_document', $printData);
    }

    public function printInvoice(Request $request, Invoice $invoice): HttpResponse
    {
        $user = $request->user();
        abort_unless(
            $user instanceof User && $user->is_active && $user->can('pos.charge-order'),
            403,
            'No autorizado para imprimir facturas.'
        );

        return $this->printService->renderInvoice($invoice);
    }

    public function verifyPin(VerifyPinRequest $request): JsonResponse
    {
        $currentUser = $request->user();
        abort_unless($currentUser instanceof User && $currentUser->is_active, 403);

        $validated = $request->validated();
        $pin = (string) $validated['pin'];

        $valid = $currentUser->verifyPin($pin);

        if (! $valid) {
            $supervisors = User::query()
                ->where('is_active', true)
                ->whereNotNull('pin_code')
                ->whereHas('roles', function ($query): void {
                    $query->whereIn('name', ['admin', 'manager']);
                })
                ->get();

            foreach ($supervisors as $supervisor) {
                if ($supervisor->verifyPin($pin)) {
                    $valid = true;
                    break;
                }
            }
        }

        if ($valid && isset($validated['table_id'])) {
            $unlocked = $request->session()->get('pos_unlocked_tables', []);
            if (! is_array($unlocked)) {
                $unlocked = [];
            }
            $tableId = (int) $validated['table_id'];
            if (! in_array($tableId, $unlocked, true)) {
                $unlocked[] = $tableId;
                $request->session()->put('pos_unlocked_tables', $unlocked);
            }
        }

        return response()->json([
            'valid' => $valid,
            'message' => $valid ? 'PIN autorizado.' : 'Código PIN incorrecto.',
        ]);
    }
}
