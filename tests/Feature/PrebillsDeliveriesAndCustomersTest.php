<?php

use App\Actions\Orders\AddOrderItemAction;
use App\Actions\Orders\CreateOrderAction;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Prebill;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\AreasAndTablesSeeder;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        CatalogAndInventorySeeder::class,
        SettingsSeeder::class,
    ]);

    $this->cajero = User::where('email', 'cajero@restaurant.com')->first();
    $this->mesero = User::where('email', 'mesero@restaurant.com')->first();
});

test('prebill is stored with unique ID and snapshot, preserves table and order active status, and triggers print according to configured print method', function () {
    $this->actingAs($this->cajero);

    $table = DiningTable::first();
    $product = Product::where('inventory_type', '!=', Product::TYPE_RAW_MATERIAL)->first();

    $order = app(CreateOrderAction::class)->execute($this->mesero, Order::TYPE_DINE_IN, $table);
    app(AddOrderItemAction::class)->execute($order, $product, 2);

    expect($table->fresh()->status)->toEqual(DiningTable::STATUS_OCCUPIED)
        ->and($order->fresh()->status)->toEqual(Order::STATUS_ACTIVE);

    // Issue prebill
    $response = $this->post("/pos/orders/{$order->id}/prebill");
    $response->assertRedirect();
    $response->assertSessionHas('print_document');

    // Verify table and order status remain UNCHANGED
    expect($table->fresh()->status)->toEqual(DiningTable::STATUS_OCCUPIED)
        ->and($order->fresh()->status)->toEqual(Order::STATUS_ACTIVE);

    // Verify Prebill record is stored with unique ID and code
    $prebill = Prebill::where('order_id', $order->id)->first();
    expect($prebill)->not->toBeNull()
        ->and($prebill->id)->toBeGreaterThan(0)
        ->and($prebill->code)->toStartWith('PRE-')
        ->and((float) $prebill->total)->toEqual((float) $order->fresh()->total)
        ->and($prebill->items_count)->toEqual(2)
        ->and($prebill->snapshot)->toBeArray()
        ->and($prebill->snapshot)->toHaveCount(1);

    // Verify automatic print payload matches configured print method (pdf)
    $printDoc = session('print_document');
    expect($printDoc)->toBeArray()
        ->and($printDoc['type'])->toEqual('prebill')
        ->and($printDoc['id'])->toEqual($prebill->id)
        ->and($printDoc['code'])->toEqual($prebill->code)
        ->and($printDoc['method'])->toEqual(Setting::getInvoicePrintMethod())
        ->and($printDoc['method'])->toEqual('pdf');

    // Verify PDF endpoint renders valid PDF binary
    $pdfResponse = $this->get("/pos/prebills/{$prebill->id}/print");
    $pdfResponse->assertSuccessful();
    expect($pdfResponse->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($pdfResponse->getContent())->toStartWith('%PDF-1.4')
        ->and($pdfResponse->getContent())->toContain($prebill->code);
});

test('charging an order triggers automatic invoice print according to configured print method and renders valid PDF document', function () {
    $this->actingAs($this->cajero);

    // Open cash shift first so payment can proceed
    $this->post('/cashier/shift/open', [
        'initial_amount' => 500,
        'notes' => 'Apertura de prueba',
    ]);

    $table = DiningTable::first();
    $product = Product::where('inventory_type', '!=', Product::TYPE_RAW_MATERIAL)->first();

    $order = app(CreateOrderAction::class)->execute($this->mesero, Order::TYPE_DINE_IN, $table);
    app(AddOrderItemAction::class)->execute($order, $product, 2);
    $order->refresh();

    $chargeResponse = $this->post("/pos/orders/{$order->id}/charge", [
        'payment_method' => 'cash',
        'received_amount' => (float) $order->total,
        'customer_name' => 'María Rodríguez',
        'customer_identification' => 'V-19887766',
    ]);

    $chargeResponse->assertRedirect();
    $chargeResponse->assertSessionHas('print_document');

    $invoice = Invoice::where('order_id', $order->id)->first();
    expect($invoice)->not->toBeNull();

    $printDoc = session('print_document');
    expect($printDoc)->toBeArray()
        ->and($printDoc['type'])->toEqual('invoice')
        ->and($printDoc['id'])->toEqual($invoice->id)
        ->and($printDoc['code'])->toEqual($invoice->invoice_number)
        ->and($printDoc['method'])->toEqual(Setting::getInvoicePrintMethod())
        ->and($printDoc['method'])->toEqual('pdf');

    // Verify Invoice PDF endpoint renders valid PDF binary
    $pdfResponse = $this->get("/pos/invoices/{$invoice->id}/print");
    $pdfResponse->assertSuccessful();
    expect($pdfResponse->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($pdfResponse->getContent())->toStartWith('%PDF-1.4')
        ->and($pdfResponse->getContent())->toContain($invoice->invoice_number)
        ->and($pdfResponse->getContent())->toContain('V-19887766');
});

test('waiter can mark ready items as delivered from POS individually or in batch', function () {
    $this->actingAs($this->mesero);

    $table = DiningTable::first();
    $product1 = Product::where('station', 'kitchen')->first();
    $product2 = Product::where('station', 'bar')->first();

    $order = app(CreateOrderAction::class)->execute($this->mesero, Order::TYPE_DINE_IN, $table);

    $item1 = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product1->id,
        'quantity' => 1,
        'unit_price' => $product1->price,
        'subtotal' => $product1->price,
        'station' => 'kitchen',
        'kds_status' => OrderItem::STATUS_READY,
        'ready_at' => now(),
    ]);

    $item2 = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product2->id,
        'quantity' => 1,
        'unit_price' => $product2->price,
        'subtotal' => $product2->price,
        'station' => 'bar',
        'kds_status' => OrderItem::STATUS_READY,
        'ready_at' => now(),
    ]);

    // 1. Deliver item1 individually
    $response1 = $this->post("/pos/orders/{$order->id}/items/{$item1->id}/deliver");
    $response1->assertRedirect();

    $item1->refresh();
    expect($item1->kds_status)->toEqual(OrderItem::STATUS_DELIVERED)
        ->and($item1->delivered_at)->not->toBeNull();

    // 2. Deliver remaining ready items in batch
    $response2 = $this->post("/pos/orders/{$order->id}/deliver-ready");
    $response2->assertRedirect();

    $item2->refresh();
    expect($item2->kds_status)->toEqual(OrderItem::STATUS_DELIVERED)
        ->and($item2->delivered_at)->not->toBeNull();
});

test('opening a table allows creating a new customer inline or storing via POS customer endpoint', function () {
    $this->actingAs($this->mesero);
    $table = DiningTable::first();

    // 1. Store customer via POS endpoint
    $responseCustomer = $this->postJson('/pos/customers', [
        'name' => 'Alejandro Morales',
        'identification_number' => 'V-18765432',
        'phone' => '0412-9988776',
    ]);
    $responseCustomer->assertSuccessful();
    expect($responseCustomer->json('customer.name'))->toEqual('Alejandro Morales');

    $customerId = $responseCustomer->json('customer.id');

    // 2. Open table with newly created customer
    $responseOrder1 = $this->post('/pos/orders', [
        'table_id' => $table->id,
        'diners_count' => 3,
        'customer_id' => $customerId,
    ]);
    $responseOrder1->assertRedirect();

    $order1 = Order::where('dining_table_id', $table->id)->latest('id')->first();
    expect($order1->customer_id)->toEqual($customerId)
        ->and($order1->customer->name)->toEqual('Alejandro Morales');

    // 3. Open another table creating customer inline on the fly
    $table2 = DiningTable::where('id', '!=', $table->id)->first();
    $responseOrder2 = $this->post('/pos/orders', [
        'table_id' => $table2->id,
        'diners_count' => 2,
        'new_customer_name' => 'Empresa Soluciones C.A.',
        'new_customer_identification' => 'J-40506070-1',
        'new_customer_phone' => '0212-5554433',
    ]);
    $responseOrder2->assertRedirect();

    $order2 = Order::where('dining_table_id', $table2->id)->latest('id')->first();
    expect($order2->customer)->not->toBeNull()
        ->and($order2->customer->name)->toEqual('Empresa Soluciones C.A.')
        ->and($order2->customer->identification_number)->toEqual('J-40506070-1');
});

test('admin orders and prebills panels render complete data and calculations without errors', function () {
    $admin = User::where('email', 'admin@restaurant.com')->first();
    $table = DiningTable::first();
    $product = Product::where('inventory_type', '!=', Product::TYPE_RAW_MATERIAL)->first();

    // Create an order with prebill
    $order = app(CreateOrderAction::class)->execute($this->mesero, Order::TYPE_DINE_IN, $table);
    app(AddOrderItemAction::class)->execute($order, $product, 3);
    $this->actingAs($this->cajero)->post("/pos/orders/{$order->id}/prebill");

    // Test Orders resource panel
    $responseOrders = $this->actingAs($admin)->get('/admin/orders');
    $responseOrders->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Admin/Orders/Index'));

    // Test Prebills resource panel
    $responsePrebills = $this->actingAs($admin)->get('/admin/prebills');
    $responsePrebills->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Admin/Prebills/Index'));
});
