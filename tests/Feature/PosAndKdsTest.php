<?php

use App\Actions\Orders\AddOrderItemAction;
use App\Actions\Orders\CreateOrderAction;
use App\Actions\Shifts\OpenCashShiftAction;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\AreasAndTablesSeeder;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);

    $this->mesero = User::where('email', 'mesero@restaurant.com')->first();
    $this->cajero = User::where('email', 'cajero@restaurant.com')->first();
    $this->cocinero = User::where('email', 'cocinero@restaurant.com')->first();
    $this->bartender = User::where('email', 'bartender@restaurant.com')->first();

    // Open a cash shift for operations
    app(OpenCashShiftAction::class)->execute($this->cajero, 100.00);
});

test('waiter can view POS index and see tables and catalog', function () {
    $this->actingAs($this->mesero);

    $response = $this->get('/pos');
    $response->assertSuccessful();
});

test('waiter can open table, add items with modifiers, and dispatch to KDS', function () {
    $this->actingAs($this->mesero);
    $table = DiningTable::first();
    $product = Product::where('station', 'kitchen')->first();

    // 1. Create order
    $response = $this->post('/pos/orders', [
        'order_type' => Order::TYPE_DINE_IN,
        'table_id' => $table->id,
        'diners_count' => 3,
    ]);
    $response->assertRedirect();

    $order = Order::where('dining_table_id', $table->id)->first();
    expect($order)->not->toBeNull()
        ->and($table->fresh()->status)->toEqual(DiningTable::STATUS_OCCUPIED);

    // 2. Add item with custom modifier
    $response = $this->post("/pos/orders/{$order->id}/items", [
        'product_id' => $product->id,
        'quantity' => 2,
        'modifiers' => ['notes' => 'Término medio, sin cebolla'],
    ]);
    $response->assertRedirect();

    $orderItem = $order->fresh()->items->first();
    expect($orderItem)->not->toBeNull()
        ->and($orderItem->quantity)->toEqual(2)
        ->and($orderItem->modifiers['notes'])->toEqual('Término medio, sin cebolla');

    // 3. Dispatch to KDS
    $response = $this->post("/pos/orders/{$order->id}/dispatch");
    $response->assertRedirect();

    expect($orderItem->fresh()->kds_status)->toEqual(OrderItem::STATUS_IN_PREPARATION)
        ->and($orderItem->fresh()->sent_to_kds_at)->not->toBeNull();
});

test('cashier can prebill and charge order via POS', function () {
    $this->actingAs($this->cajero);
    $table = DiningTable::first();
    $product = Product::first();

    // Create active order with item
    $order = Order::create([
        'code' => 'ORD-POS-CHARGE',
        'user_id' => $this->mesero->id,
        'dining_table_id' => $table->id,
        'order_type' => Order::TYPE_DINE_IN,
        'status' => Order::STATUS_ACTIVE,
        'diners_count' => 2,
        'subtotal' => $product->price,
        'tax' => round($product->price * 0.16, 2),
        'total' => round($product->price * 1.16, 2),
        'opened_at' => now(),
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price' => $product->price,
        'subtotal' => $product->price,
        'station' => $product->station,
        'kds_status' => OrderItem::STATUS_READY,
    ]);

    $table->update(['status' => DiningTable::STATUS_OCCUPIED]);

    // Screen-only prebill review is strictly non-printable and does NOT change table or order status
    $reviewResponse = $this->getJson("/pos/orders/{$order->id}/prebill-review");
    $reviewResponse->assertSuccessful();

    $summary = $reviewResponse->json('summary');
    expect($table->fresh()->status)->toEqual(DiningTable::STATUS_OCCUPIED)
        ->and($order->fresh()->status)->toEqual(Order::STATUS_ACTIVE)
        ->and(Schema::hasTable('prebills'))->toBeFalse()
        ->and($summary['is_non_fiscal'])->toBeTrue()
        ->and($summary['printable'])->toBeFalse()
        ->and($summary['order_code'])->toEqual($order->code);

    // Charge with cash
    $total = (float) $order->fresh()->total;
    $response = $this->post("/pos/orders/{$order->id}/charge", [
        'payment_method' => 'cash',
        'received_amount' => $total + 50.00,
        'customer_name' => 'Cliente Mostrador',
        'customer_identification' => 'V-12345678',
        'tip' => 5.00,
    ]);
    $response->assertRedirect();

    expect($order->fresh()->status)->toEqual(Order::STATUS_PAID)
        ->and($table->fresh()->status)->toEqual(DiningTable::STATUS_AVAILABLE);
});

test('cashier can charge order via POS with multiple payment methods (split payment)', function () {
    $table = DiningTable::first();
    $this->actingAs($this->cajero);

    // Create order with items
    $order = app(CreateOrderAction::class)->execute($this->cajero, Order::TYPE_DINE_IN, $table);
    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first();
    app(AddOrderItemAction::class)->execute($order, $burger, 1);
    $order->refresh();
    $total = (float) $order->total; // 165.0 (IVA included)

    $part1 = 65.00;
    $part2 = round($total - $part1, 2); // 100.00

    $response = $this->post("/pos/orders/{$order->id}/charge", [
        'payment_method' => 'split',
        'customer_name' => 'Maria Gonzalez',
        'customer_identification' => 'V-20123456',
        'payments' => [
            [
                'method' => 'cash',
                'amount' => $part1,
                'received_amount' => 100.00,
            ],
            [
                'method' => 'pago_movil',
                'amount' => $part2,
                'reference' => 'PM-987654',
            ],
        ],
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $order->refresh();
    expect($order->status)->toEqual(Order::STATUS_PAID);
    expect($table->fresh()->status)->toEqual(DiningTable::STATUS_AVAILABLE);

    $invoice = $order->invoice;
    expect($invoice)->not->toBeNull();
    expect($invoice->payment_method)->toEqual('split');
    expect($invoice->total)->toEqual($total);
    expect($invoice->change_amount)->toEqual(35.00);
    expect($invoice->payment_breakdown['payments'])->toHaveCount(2);
});

test('kitchen and bar staff can view KDS stations, update item status and bump tickets', function () {
    $table = DiningTable::first();
    $kitchenProduct = Product::where('station', 'kitchen')->first();
    $barProduct = Product::where('station', 'bar')->first();

    $order = Order::create([
        'code' => 'ORD-KDS-001',
        'user_id' => $this->mesero->id,
        'dining_table_id' => $table->id,
        'status' => Order::STATUS_ACTIVE,
        'diners_count' => 2,
        'subtotal' => 100,
        'tax' => 16,
        'total' => 116,
        'opened_at' => now(),
    ]);

    $kitchenItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $kitchenProduct->id,
        'quantity' => 2,
        'unit_price' => $kitchenProduct->price,
        'subtotal' => 2 * $kitchenProduct->price,
        'station' => 'kitchen',
        'kds_status' => OrderItem::STATUS_PENDING,
        'sent_to_kds_at' => now(),
    ]);

    $barItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $barProduct->id,
        'quantity' => 1,
        'unit_price' => $barProduct->price,
        'subtotal' => $barProduct->price,
        'station' => 'bar',
        'kds_status' => OrderItem::STATUS_PENDING,
        'sent_to_kds_at' => now(),
    ]);

    // 1. Cook views Kitchen KDS
    $this->actingAs($this->cocinero);
    $response = $this->get('/kds/kitchen');
    $response->assertSuccessful();

    // 2. Cook updates item status
    $this->patch("/kds/items/{$kitchenItem->id}/status", [
        'status' => OrderItem::STATUS_IN_PREPARATION,
    ]);
    expect($kitchenItem->fresh()->kds_status)->toEqual(OrderItem::STATUS_IN_PREPARATION);

    // 3. Bartender views Bar KDS and bumps whole ticket
    $this->actingAs($this->bartender);
    $response = $this->get('/kds/bar');
    $response->assertSuccessful();

    $this->post("/kds/orders/{$order->id}/bump/bar");
    expect($barItem->fresh()->kds_status)->toEqual(OrderItem::STATUS_READY);
});

test('opening a table allows any positive diners count without table capacity limit', function () {
    $this->actingAs($this->mesero);
    $table = DiningTable::first();

    $this->post('/pos/orders', [
        'table_id' => $table->id,
        'diners_count' => 0,
    ])->assertSessionHasErrors('diners_count');

    $this->post('/pos/orders', [
        'table_id' => $table->id,
        'diners_count' => 75,
    ])->assertRedirect();

    $order = Order::where('dining_table_id', $table->id)->latest('id')->firstOrFail();
    expect($order->diners_count)->toBe(75);
});
