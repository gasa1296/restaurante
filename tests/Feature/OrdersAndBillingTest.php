<?php

use App\Actions\Billing\ProcessPaymentAction;
use App\Actions\Orders\AddOrderItemAction;
use App\Actions\Orders\CreateOrderAction;
use App\Actions\Orders\DispatchOrderToKdsAction;
use App\Actions\Shifts\CloseCashShiftAction;
use App\Actions\Shifts\OpenCashShiftAction;
use App\Models\CashShift;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\AreasAndTablesSeeder;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);
});

test('creating a dine-in order marks the table as occupied', function () {
    $waiter = User::where('email', 'mesero@restaurant.com')->first();
    $table = DiningTable::first();

    expect($table->status)->toEqual(DiningTable::STATUS_AVAILABLE);

    $action = app(CreateOrderAction::class);
    $order = $action->execute($waiter, Order::TYPE_DINE_IN, $table, dinersCount: 2);

    expect($order->status)->toEqual(Order::STATUS_ACTIVE)
        ->and($order->dining_table_id)->toEqual($table->id)
        ->and($order->diners_count)->toEqual(2);

    $table->refresh();
    expect($table->status)->toEqual(DiningTable::STATUS_OCCUPIED);
});

test('adding items recomputes order subtotal, tax and total', function () {
    $waiter = User::where('email', 'mesero@restaurant.com')->first();
    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($waiter, Order::TYPE_DINE_IN, $table);

    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first(); // 165.0
    $coke = Product::where('sku', 'PROD-COCA')->first(); // 35.0

    $addItemAction = app(AddOrderItemAction::class);

    $addItemAction->execute($order, $burger, 2);
    $order->refresh();

    // 2 * 165 = 330 subtotal (IVA 16% included): Base = 330/1.16 = 284.48, IVA = 45.52, total = 330.0
    expect($order->subtotal)->toEqual(330.0);
    expect($order->tax)->toEqual(45.52);
    expect($order->total)->toEqual(330.0);

    $addItemAction->execute($order, $coke, 2);
    $order->refresh();

    // 330 + 70 = 400 subtotal (IVA 16% included): IVA = 45.52 + 9.66 = 55.18, total = 400.0
    expect($order->subtotal)->toEqual(400.0);
    expect($order->tax)->toEqual(55.18);
    expect($order->total)->toEqual(400.0);
    expect($order->items)->toHaveCount(2);
});

test('dispatching order to KDS updates pending items to in_preparation', function () {
    $waiter = User::where('email', 'mesero@restaurant.com')->first();
    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($waiter, Order::TYPE_DINE_IN, $table);

    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first();
    $mojito = Product::where('sku', 'PROD-MOJITO')->first();

    $addItem = app(AddOrderItemAction::class);
    $itemKitchen = $addItem->execute($order, $burger, 1);
    $itemBar = $addItem->execute($order, $mojito, 1);

    expect($itemKitchen->kds_status)->toEqual(OrderItem::STATUS_PENDING);
    expect($itemBar->kds_status)->toEqual(OrderItem::STATUS_PENDING);

    $dispatch = app(DispatchOrderToKdsAction::class);
    $result = $dispatch->execute($order);

    expect($result['kitchen_count'])->toEqual(1);
    expect($result['bar_count'])->toEqual(1);

    $itemKitchen->refresh();
    $itemBar->refresh();

    expect($itemKitchen->kds_status)->toEqual(OrderItem::STATUS_IN_PREPARATION);
    expect($itemKitchen->sent_to_kds_at)->not->toBeNull();
    expect($itemBar->kds_status)->toEqual(OrderItem::STATUS_IN_PREPARATION);
    expect($itemBar->sent_to_kds_at)->not->toBeNull();
});

test('full payment flow with cash shift, invoice generation, table liberation, and inventory deduction', function () {
    $cashier = User::where('email', 'cajero@restaurant.com')->first();
    $waiter = User::where('email', 'mesero@restaurant.com')->first();
    $table = DiningTable::first();

    // 1. Open cash shift with 1000.00
    $shift = app(OpenCashShiftAction::class)->execute($cashier, 1000.0);
    expect($shift->status)->toEqual(CashShift::STATUS_OPEN);
    expect($shift->expected_cash)->toEqual(1000.0);

    // 2. Create order and add items
    $order = app(CreateOrderAction::class)->execute($waiter, Order::TYPE_DINE_IN, $table);
    $coke = Product::where('sku', 'PROD-COCA')->first(); // 35.0
    $initialCokeStock = $coke->getCurrentStock(); // 96.0

    app(AddOrderItemAction::class)->execute($order, $coke, 2);
    $order->refresh();
    // Subtotal (with IVA 16% included): 70.0 -> Base = 70/1.16 = 60.34, IVA = 9.66, Total = 70.0

    // 3. Process cash payment of 70.0 with 100 cash (change 30.0)
    $paymentAction = app(ProcessPaymentAction::class);
    $invoice = $paymentAction->execute(
        $order,
        paymentMethod: 'cash',
        amount: $order->total,
        cashier: $cashier,
        payload: [
            'received_amount' => 100.0,
            'customer_name' => 'Cliente Mostrador',
            'customer_identification' => 'V-12345678',
        ]
    );

    expect($invoice)->toBeInstanceOf(Invoice::class);
    expect($invoice->total)->toEqual(70.0);
    expect($invoice->tax)->toEqual(9.66);
    expect($invoice->change_amount)->toEqual(30.0);
    expect($invoice->payment_method)->toEqual('cash');

    // 4. Verify order is marked paid and table is freed
    $order->refresh();
    $table->refresh();
    expect($order->status)->toEqual(Order::STATUS_PAID);
    expect($table->status)->toEqual(DiningTable::STATUS_AVAILABLE);

    // 5. Verify cash shift updated
    $shift->refresh();
    expect($shift->expected_cash)->toEqual(1070.0);

    // 6. Verify inventory was deducted
    $coke->refresh();
    expect($coke->getCurrentStock())->toEqual($initialCokeStock - 2);

    // 7. Close cash shift with actual counted cash = 1070.0
    $closedShift = app(CloseCashShiftAction::class)->execute($shift, 1070.0, 'Arqueo perfecto');
    expect($closedShift->status)->toEqual(CashShift::STATUS_CLOSED);
    expect($closedShift->difference)->toEqual(0.0);
});

test('order can be paid using multiple payment methods (split payment)', function () {
    $cashier = User::where('email', 'cajero@restaurant.com')->first();
    $waiter = User::where('email', 'mesero@restaurant.com')->first();
    $table = DiningTable::first();

    $shift = app(OpenCashShiftAction::class)->execute($cashier, 500.0);

    $order = app(CreateOrderAction::class)->execute($waiter, Order::TYPE_DINE_IN, $table);
    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first(); // 165.0
    app(AddOrderItemAction::class)->execute($order, $burger, 1);
    $order->refresh();
    // Subtotal (with IVA 16% included): 165.0 -> Base = 165/1.16 = 142.24, IVA = 22.76, Total = 165.0

    $paymentAction = app(ProcessPaymentAction::class);

    // Pay 165.0 split into: Bs. 65.0 in Cash, Bs. 100 in Card
    $invoice = $paymentAction->execute(
        order: $order,
        paymentMethod: Invoice::METHOD_SPLIT,
        amount: $order->total,
        cashier: $cashier,
        payload: [
            'customer_name' => 'Cliente Pago Mixto',
            'customer_identification' => 'J-12345678-9',
            'payments' => [
                [
                    'method' => 'cash',
                    'amount' => 65.0,
                    'received_amount' => 100.0, // 35.0 change
                ],
                [
                    'method' => 'card',
                    'amount' => 100.0,
                    'reference' => 'POS-CARD-9912',
                    'last4' => '4432',
                ],
            ],
        ]
    );

    expect($invoice)->toBeInstanceOf(Invoice::class);
    expect($invoice->payment_method)->toEqual('split');
    expect($invoice->total)->toEqual(165.0);
    expect($invoice->tax)->toEqual(22.76);
    expect($invoice->change_amount)->toEqual(35.0);
    expect($invoice->payment_breakdown)->toHaveKey('payments');
    expect($invoice->payment_breakdown['payments'])->toHaveCount(2);

    $order->refresh();
    expect($order->status)->toEqual(Order::STATUS_PAID);

    // Only the cash portion (65.0) should be added to expected_cash in shift
    $shift->refresh();
    expect($shift->expected_cash)->toEqual(565.0);
});

test('split payment validation rejects mismatch in total or missing reference on non-cash', function () {
    $cashier = User::where('email', 'cajero@restaurant.com')->first();
    $waiter = User::where('email', 'mesero@restaurant.com')->first();
    $table = DiningTable::first();

    $order = app(CreateOrderAction::class)->execute($waiter, Order::TYPE_DINE_IN, $table);
    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first();
    app(AddOrderItemAction::class)->execute($order, $burger, 1);
    $order->refresh();

    $paymentAction = app(ProcessPaymentAction::class);

    // 1. Mismatch: Order total is 165.0, but sum is 150.0
    expect(function () use ($paymentAction, $order, $cashier) {
        $paymentAction->execute(
            order: $order,
            paymentMethod: Invoice::METHOD_SPLIT,
            amount: $order->total,
            cashier: $cashier,
            payload: [
                'customer_name' => 'Cliente',
                'customer_identification' => 'V-11111111',
                'payments' => [
                    ['method' => 'cash', 'amount' => 50.0],
                    ['method' => 'card', 'amount' => 100.0, 'reference' => '123'],
                ],
            ]
        );
    })->toThrow(InvalidArgumentException::class);

    // 2. Missing reference on card
    expect(function () use ($paymentAction, $order, $cashier) {
        $paymentAction->execute(
            order: $order,
            paymentMethod: Invoice::METHOD_SPLIT,
            amount: $order->total,
            cashier: $cashier,
            payload: [
                'customer_name' => 'Cliente',
                'customer_identification' => 'V-11111111',
                'payments' => [
                    ['method' => 'cash', 'amount' => 65.0],
                    ['method' => 'card', 'amount' => 100.0, 'reference' => ''],
                ],
            ]
        );
    })->toThrow(InvalidArgumentException::class);
});
