<?php

use App\Models\Area;
use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('product prices and stock are stored multiplied by 100 as integers in the database and retrieved as 2-decimal floats', function () {
    $category = Category::create([
        'name' => 'Comida Rápida',
        'slug' => 'comida-rapida',
        'is_active' => true,
    ]);

    $product = Product::create([
        'category_id' => $category->id,
        'sku' => 'TEST-PROD-001',
        'name' => 'Hamburguesa Especial',
        'type' => 'simple',
        'price' => 15.75,
        'cost' => 8.50,
        'average_cost' => 8.50,
        'current_stock' => 50.25,
        'minimum_stock' => 10.00,
        'tax_rate' => 16.00,
        'is_active' => true,
    ]);

    // Raw database verification:
    // - price and tax_rate use CentIntegerCast (x100, 2 decimals)
    // - cost, average_cost, current_stock, minimum_stock use ScaledIntegerCast (x10000, 4 decimals)
    $rawProduct = DB::table('products')->where('id', $product->id)->first();
    expect((int) $rawProduct->price)->toBe(1575)
        ->and((int) $rawProduct->cost)->toBe(85000)
        ->and((int) $rawProduct->average_cost)->toBe(85000)
        ->and((int) $rawProduct->current_stock)->toBe(502500)
        ->and((int) $rawProduct->minimum_stock)->toBe(100000)
        ->and((int) $rawProduct->tax_rate)->toBe(1600);

    // Eloquent model verification
    $freshProduct = Product::find($product->id);
    expect($freshProduct->price)->toBe(15.75)
        ->and($freshProduct->cost)->toBe(8.50)
        ->and($freshProduct->average_cost)->toBe(8.50)
        ->and($freshProduct->current_stock)->toBe(50.25)
        ->and($freshProduct->minimum_stock)->toBe(10.00)
        ->and($freshProduct->tax_rate)->toBe(16.00);

    // Update via Eloquent
    $freshProduct->update([
        'price' => 20.99,
        'current_stock' => 75.5025,
    ]);

    $rawUpdated = DB::table('products')->where('id', $product->id)->first();
    expect((int) $rawUpdated->price)->toBe(2099)
        ->and((int) $rawUpdated->current_stock)->toBe(755025);

    $freshUpdated = Product::find($product->id);
    expect($freshUpdated->price)->toBe(20.99)
        ->and($freshUpdated->current_stock)->toBe(75.5025);
});

test('order and order items store currency values multiplied by 100 as integers and return them as floats', function () {
    $user = User::factory()->create();
    $category = Category::create([
        'name' => 'Bebidas',
        'slug' => 'bebidas',
        'is_active' => true,
    ]);
    $area = Area::create(['name' => 'Terraza']);
    $table = DiningTable::create([
        'area_id' => $area->id,
        'identifier' => 'M10',
        'status' => DiningTable::STATUS_AVAILABLE,
        'capacity' => 4,
    ]);
    $product = Product::create([
        'category_id' => $category->id,
        'sku' => 'BEB-001',
        'name' => 'Refresco',
        'type' => 'simple',
        'price' => 10.00,
        'cost' => 5.00,
        'current_stock' => 100,
        'minimum_stock' => 10,
        'is_active' => true,
    ]);

    $order = Order::create([
        'dining_table_id' => $table->id,
        'user_id' => $user->id,
        'code' => 'ORD-9999',
        'status' => 'pending',
        'type' => 'dine_in',
        'subtotal' => 25.50,
        'tax' => 4.08,
        'discount' => 2.00,
        'tip' => 3.00,
        'total' => 30.58,
    ]);

    $orderItem = OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'quantity' => 2,
        'unit_price' => 12.75,
        'subtotal' => 25.50,
        'tax_rate' => 16.00,
        'tax' => 4.08,
        'notes' => 'Sin hielo',
    ]);

    // Check Raw SQL in DB
    $rawOrder = DB::table('orders')->where('id', $order->id)->first();
    expect((int) $rawOrder->subtotal)->toBe(2550)
        ->and((int) $rawOrder->tax)->toBe(408)
        ->and((int) $rawOrder->discount)->toBe(200)
        ->and((int) $rawOrder->tip)->toBe(300)
        ->and((int) $rawOrder->total)->toBe(3058);

    $rawOrderItem = DB::table('order_items')->where('id', $orderItem->id)->first();
    expect((int) $rawOrderItem->unit_price)->toBe(1275)
        ->and((int) $rawOrderItem->subtotal)->toBe(2550)
        ->and((int) $rawOrderItem->tax_rate)->toBe(1600)
        ->and((int) $rawOrderItem->tax)->toBe(408);

    // Check Eloquent Accessors
    $freshOrder = Order::find($order->id);
    expect($freshOrder->subtotal)->toBe(25.50)
        ->and($freshOrder->tax)->toBe(4.08)
        ->and($freshOrder->discount)->toBe(2.00)
        ->and($freshOrder->tip)->toBe(3.00)
        ->and($freshOrder->total)->toBe(30.58);

    $freshOrderItem = OrderItem::find($orderItem->id);
    expect($freshOrderItem->unit_price)->toBe(12.75)
        ->and($freshOrderItem->subtotal)->toBe(25.50)
        ->and($freshOrderItem->tax_rate)->toBe(16.00)
        ->and($freshOrderItem->tax)->toBe(4.08);
});

test('invoices and cash shifts store cent integers in DB and display floats', function () {
    $user = User::factory()->create();
    $customer = Customer::create([
        'name' => 'Carlos Perez',
        'identification_number' => 'V-99887766',
    ]);
    $category = Category::create([
        'name' => 'General',
        'slug' => 'general',
        'is_active' => true,
    ]);
    $area = Area::create(['name' => 'Comedor Principal']);
    $table = DiningTable::create([
        'area_id' => $area->id,
        'identifier' => 'M1',
        'status' => DiningTable::STATUS_AVAILABLE,
        'capacity' => 2,
    ]);
    $order = Order::create([
        'dining_table_id' => $table->id,
        'user_id' => $user->id,
        'code' => 'ORD-0001',
        'status' => 'pending',
        'type' => 'dine_in',
        'subtotal' => 100.50,
        'tax' => 16.08,
        'total' => 116.58,
    ]);
    $product = Product::create([
        'category_id' => $category->id,
        'sku' => 'PROD-001',
        'name' => 'Item 1',
        'type' => 'simple',
        'price' => 50.00,
        'cost' => 20.00,
        'current_stock' => 10,
        'minimum_stock' => 2,
        'is_active' => true,
    ]);

    $invoice = Invoice::create([
        'order_id' => $order->id,
        'customer_id' => $customer->id,
        'invoice_number' => 'FAC-0001',
        'subtotal' => 100.50,
        'tax' => 16.08,
        'tip' => 10.00,
        'total' => 126.58,
        'payment_method' => 'cash',
        'received_amount' => 150.00,
        'change_amount' => 23.42,
        'currency' => 'USD',
        'exchange_rate' => 1.00,
    ]);

    $shift = CashShift::create([
        'user_id' => $user->id,
        'opened_at' => now(),
        'initial_amount' => 200.00,
        'status' => 'open',
    ]);

    $cashMovement = CashMovement::create([
        'cash_shift_id' => $shift->id,
        'user_id' => $user->id,
        'type' => 'manual_in',
        'amount' => 45.50,
        'reason' => 'Cambio extra en caja',
    ]);

    // Raw SQL verification
    $rawInvoice = DB::table('invoices')->where('id', $invoice->id)->first();
    expect((int) $rawInvoice->subtotal)->toBe(10050)
        ->and((int) $rawInvoice->tax)->toBe(1608)
        ->and((int) $rawInvoice->tip)->toBe(1000)
        ->and((int) $rawInvoice->total)->toBe(12658)
        ->and((int) $rawInvoice->received_amount)->toBe(15000)
        ->and((int) $rawInvoice->change_amount)->toBe(2342);

    $rawShift = DB::table('cash_shifts')->where('id', $shift->id)->first();
    expect((int) $rawShift->initial_amount)->toBe(20000);

    $rawMovement = DB::table('cash_movements')->where('id', $cashMovement->id)->first();
    expect((int) $rawMovement->amount)->toBe(4550);

    // Eloquent verification
    $freshInvoice = Invoice::find($invoice->id);
    expect($freshInvoice->subtotal)->toBe(100.50)
        ->and($freshInvoice->tax)->toBe(16.08)
        ->and($freshInvoice->tip)->toBe(10.00)
        ->and($freshInvoice->total)->toBe(126.58)
        ->and($freshInvoice->received_amount)->toBe(150.00)
        ->and($freshInvoice->change_amount)->toBe(23.42);

    $freshShift = CashShift::find($shift->id);
    expect($freshShift->initial_amount)->toBe(200.00);

    $freshMovement = CashMovement::find($cashMovement->id);
    expect($freshMovement->amount)->toBe(45.50);
});

test('raw material creation assigns raw_material inventory_type automatically', function () {
    $rm = RawMaterial::create([
        'name' => 'Test Insumo',
        'code' => 'RM-X1',
        'current_stock' => 10,
    ]);
    $raw = DB::table('products')->where('id', $rm->id)->first();
    expect($rm->inventory_type)->toBe('raw_material')
        ->and($raw->inventory_type)->toBe('raw_material');
});

test('recipes and exchange rates preserve 4 decimal precision via ScaledIntegerCast', function () {
    $spice = RawMaterial::create([
        'name' => 'Azafrán Premium',
        'code' => 'RM-SAFFRON',
        'current_stock' => 1.5000,
        'cost' => 1200.00,
    ]);

    $dish = Product::create([
        'name' => 'Paella Especial',
        'sku' => 'PROD-PAELLA',
        'inventory_type' => Product::TYPE_COMPOUND,
        'price' => 300.00,
    ]);

    $recipe = Recipe::create([
        'product_id' => $dish->id,
        'ingredient_type' => 'raw_material',
        'ingredient_id' => $spice->id,
        'quantity' => 0.0040,
        'yield_factor' => 0.9250,
    ]);

    $rawRecipe = DB::table('recipes')->where('id', $recipe->id)->first();
    expect((int) $rawRecipe->quantity)->toBe(40)
        ->and((int) $rawRecipe->yield_factor)->toBe(9250);

    $freshRecipe = Recipe::find($recipe->id);
    expect($freshRecipe->quantity)->toBe(0.004)
        ->and($freshRecipe->yield_factor)->toBe(0.925);

    $rate = ExchangeRate::create([
        'currency' => 'USD',
        'rate' => 45.6789,
        'source' => 'BCV Test',
        'is_active' => true,
        'fetched_at' => now(),
    ]);

    $rawRate = DB::table('exchange_rates')->where('id', $rate->id)->first();
    expect((int) $rawRate->rate)->toBe(456789)
        ->and(ExchangeRate::find($rate->id)->rate)->toBe(45.6789);
});
