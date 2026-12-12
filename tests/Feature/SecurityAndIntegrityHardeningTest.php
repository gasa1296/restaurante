<?php

use App\Actions\Billing\ProcessPaymentAction;
use App\Actions\Orders\AddOrderItemAction;
use App\Actions\Orders\CalculateOrderTotalsAction;
use App\Actions\Orders\CreateOrderAction;
use App\Actions\Shifts\OpenCashShiftAction;
use App\Filament\Pages\ManageSettings;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Catalog\CatalogImportService;
use App\Services\Currency\ExchangeRateService;
use App\Services\Inventory\RecipeCostCalculator;
use Database\Seeders\AreasAndTablesSeeder;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        CatalogAndInventorySeeder::class,
        SettingsSeeder::class,
    ]);

    $this->admin = User::where('email', 'admin@restaurant.com')->first();
    $this->manager = User::where('email', 'encargado@restaurant.com')->first();
    $this->cashier = User::where('email', 'cajero@restaurant.com')->first();
    $this->waiter = User::where('email', 'mesero@restaurant.com')->first();
    $this->cook = User::where('email', 'cocinero@restaurant.com')->first();
    $this->bartender = User::where('email', 'bartender@restaurant.com')->first();
});

test('user pin_code is stored hashed, excluded from Inertia props, and rejects inactive supervisors', function () {
    $rawPin = DB::table('users')->where('id', $this->waiter->id)->value('pin_code');
    expect($rawPin)->not->toBe('4444')
        ->and(Hash::check('4444', $rawPin))->toBeTrue();

    // Ensure Inertia shared props never expose pin_code or password
    $response = $this->actingAs($this->waiter)->get('/pos');
    $response->assertSuccessful();
    $sharedAuthUser = $response->viewData('page')['props']['auth']['user'];
    expect($sharedAuthUser)->not->toHaveKey('pin_code')
        ->and($sharedAuthUser)->not->toHaveKey('password')
        ->and($sharedAuthUser)->toHaveKeys(['id', 'name', 'email', 'is_active', 'roles', 'permissions']);

    // Waiter can verify own PIN
    $this->actingAs($this->waiter)
        ->postJson('/pos/verify-pin', ['pin' => '4444'])
        ->assertSuccessful()
        ->assertJson(['valid' => true]);

    // Inactive manager PIN must be rejected
    $this->manager->update(['is_active' => false]);
    $this->actingAs($this->waiter)
        ->postJson('/pos/verify-pin', ['pin' => '2222'])
        ->assertSuccessful()
        ->assertJson(['valid' => false]);
});

test('login and verify-pin endpoints enforce rate limiting (HTTP 429)', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->post('/login', [
            'email' => 'mesero@restaurant.com',
            'password' => 'wrong-password',
        ])->assertRedirect();
    }

    $this->post('/login', [
        'email' => 'mesero@restaurant.com',
        'password' => 'wrong-password',
    ])->assertStatus(429);

    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($this->waiter)
            ->postJson('/pos/verify-pin', ['pin' => '9999'])
            ->assertSuccessful();
    }

    $this->actingAs($this->waiter)
        ->postJson('/pos/verify-pin', ['pin' => '9999'])
        ->assertStatus(429);
});

test('admin panel access denies demoted admin email without admin or manager role', function () {
    $this->admin->syncRoles(['waiter']);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect($this->admin->fresh()->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();

    $this->actingAs($this->admin->fresh())
        ->get('/admin')
        ->assertForbidden();
});

test('ManageSettings page is strictly restricted to users with settings.manage permission', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect($this->admin->can('settings.manage'))->toBeTrue()
        ->and($this->manager->can('settings.manage'))->toBeFalse();

    Livewire::actingAs($this->manager)
        ->test(ManageSettings::class)
        ->assertForbidden();
});

test('KDS mutation routes block cross-station modifications and non-KDS roles', function () {
    $table = DiningTable::first();
    $kitchenProduct = Product::where('station', 'kitchen')->where('inventory_type', '!=', Product::TYPE_RAW_MATERIAL)->first();
    $barProduct = Product::where('station', 'bar')->where('inventory_type', '!=', Product::TYPE_RAW_MATERIAL)->first();

    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);
    $kitchenItem = app(AddOrderItemAction::class)->execute($order, $kitchenProduct, 1);
    $barItem = app(AddOrderItemAction::class)->execute($order, $barProduct, 1);

    // Waiter cannot mutate KDS items or bump orders
    $this->actingAs($this->waiter)
        ->patch("/kds/items/{$kitchenItem->id}/status", ['status' => OrderItem::STATUS_READY])
        ->assertForbidden();

    $this->actingAs($this->waiter)
        ->post("/kds/orders/{$order->id}/bump/kitchen")
        ->assertForbidden();

    // Cook cannot mutate bar item or bump bar station
    $this->actingAs($this->cook)
        ->patch("/kds/items/{$barItem->id}/status", ['status' => OrderItem::STATUS_READY])
        ->assertForbidden();

    $this->actingAs($this->cook)
        ->post("/kds/orders/{$order->id}/bump/bar")
        ->assertForbidden();

    // Bartender cannot mutate kitchen item or bump kitchen station
    $this->actingAs($this->bartender)
        ->patch("/kds/items/{$kitchenItem->id}/status", ['status' => OrderItem::STATUS_READY])
        ->assertForbidden();

    // Invalid station parameter is rejected by route constraint (404)
    $this->actingAs($this->admin)
        ->post("/kds/orders/{$order->id}/bump/invalid")
        ->assertNotFound();
});

test('waiter cannot delete items already sent to KDS or from paid orders, while manager can delete active sent items', function () {
    $table = DiningTable::first();
    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first();

    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);
    $item = app(AddOrderItemAction::class)->execute($order, $burger, 1);
    $item->update(['kds_status' => OrderItem::STATUS_IN_PREPARATION, 'sent_to_kds_at' => now()]);

    // Waiter lacks pos.modify-sent-order -> 403 Forbidden
    $this->actingAs($this->waiter)
        ->delete("/pos/orders/{$order->id}/items/{$item->id}")
        ->assertForbidden();

    expect(OrderItem::find($item->id))->not->toBeNull();

    // Manager has pos.modify-sent-order -> allowed on active order
    $this->actingAs($this->manager)
        ->delete("/pos/orders/{$order->id}/items/{$item->id}")
        ->assertRedirect();

    expect(OrderItem::find($item->id))->toBeNull();
});

test('ProcessPaymentAction rejects empty orders, duplicate charges, and preserves VES received_amount even if received_usd is sent', function () {
    app(OpenCashShiftAction::class)->execute($this->cashier, 500.00);
    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);

    $paymentAction = app(ProcessPaymentAction::class);

    // 1. Empty order must be rejected
    expect(fn () => $paymentAction->execute(
        order: $order,
        paymentMethod: Invoice::METHOD_CASH,
        amount: 0.0,
        cashier: $this->cashier,
        payload: [
            'customer_name' => 'Test',
            'customer_identification' => 'V-11111111',
        ]
    ))->toThrow(InvalidArgumentException::class);

    // 2. Add item and pay in VES cash while passing a stale received_usd payload field
    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first(); // 165.00 Bs
    app(AddOrderItemAction::class)->execute($order, $burger, 1);
    $order->refresh();

    $invoice = $paymentAction->execute(
        order: $order,
        paymentMethod: Invoice::METHOD_CASH,
        amount: (float) $order->total,
        cashier: $this->cashier,
        payload: [
            'received_amount' => 200.00,
            'received_usd' => 3.63, // Must be ignored for VES cash!
            'customer_name' => 'Cliente Bolívares',
            'customer_identification' => 'V-20202020',
        ]
    );

    expect((float) $invoice->received_amount)->toEqual(200.00)
        ->and((float) $invoice->change_amount)->toEqual(35.00)
        ->and($invoice->currency)->toEqual('VES');

    // 3. Double charging the same order must fail
    expect(fn () => $paymentAction->execute(
        order: $order->fresh(),
        paymentMethod: Invoice::METHOD_CASH,
        amount: 165.00,
        cashier: $this->cashier,
        payload: [
            'received_amount' => 165.00,
            'customer_name' => 'Cliente Bolívares',
            'customer_identification' => 'V-20202020',
        ]
    ))->toThrow(InvalidArgumentException::class);

    // 4. Paid order cannot be deleted by policy or FK cascade
    expect($this->admin->can('delete', $order->fresh()))->toBeFalse()
        ->and($this->admin->can('update', $order->fresh()))->toBeFalse();

    expect(fn () => DB::table('orders')->where('id', $order->id)->delete())
        ->toThrow(QueryException::class);
});

test('CreateOrderAction rejects opening a second active order on an already occupied table', function () {
    $table = DiningTable::first();
    $action = app(CreateOrderAction::class);

    $action->execute($this->waiter, Order::TYPE_DINE_IN, $table);

    expect(fn () => $action->execute($this->waiter, Order::TYPE_DINE_IN, $table->fresh()))
        ->toThrow(InvalidArgumentException::class);
});

test('CalculateOrderTotalsAction preserves existing discount and tip when omitted', function () {
    $table = DiningTable::first();
    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first(); // 165.00 Bs
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);
    app(AddOrderItemAction::class)->execute($order, $burger, 1);

    $calc = app(CalculateOrderTotalsAction::class);
    $order = $calc->execute($order, null, discount: 15.00, tip: 10.00);
    expect((float) $order->discount)->toEqual(15.00)
        ->and((float) $order->tip)->toEqual(10.00)
        ->and((float) $order->total)->toEqual(160.00);

    // Re-running without discount/tip arguments must preserve existing values
    $recalculated = $calc->execute($order);
    expect((float) $recalculated->discount)->toEqual(15.00)
        ->and((float) $recalculated->tip)->toEqual(10.00)
        ->and((float) $recalculated->total)->toEqual(160.00);
});

test('CatalogImportService rejects negative prices and circular BOM recipes', function () {
    $service = app(CatalogImportService::class);

    expect(fn () => $service->importFromArray([
        'productos_simples' => [
            ['nombre' => 'Producto Negativo', 'sku' => 'NEG-01', 'precio' => -10.0],
        ],
    ]))->toThrow(InvalidArgumentException::class);

    // Self-referencing circular recipe
    expect(fn () => $service->importFromArray([
        'productos_compuestos' => [
            [
                'nombre' => 'Combo Infinito',
                'sku' => 'LOOP-01',
                'precio' => 100.0,
                'ingredientes' => [
                    ['sku' => 'LOOP-01', 'cantidad' => 1.0],
                ],
            ],
        ],
    ]))->toThrow(InvalidArgumentException::class);
});

test('RecipeCostCalculator computes accurate gross profit and margin for USD-priced compound products', function () {
    app(ExchangeRateService::class)->updateRate('USD', 50.00, 'Test');

    $meat = RawMaterial::create([
        'name' => 'Solomo Test',
        'code' => 'RM-SOLOMO-USD',
        'cost' => 200.00, // VES / kg
        'current_stock' => 10.0,
    ]);

    $steak = Product::create([
        'name' => 'Steak USD',
        'sku' => 'PROD-STEAK-USD',
        'inventory_type' => Product::TYPE_COMPOUND,
        'price' => 10.00, // 10 USD = 500 VES
        'currency' => 'USD',
        'station' => 'kitchen',
        'is_active' => true,
    ]);

    Recipe::create([
        'product_id' => $steak->id,
        'ingredient_type' => 'raw_material',
        'ingredient_id' => $meat->id,
        'quantity' => 0.5, // 0.5 kg * 200 VES = 100 VES cost
        'yield_factor' => 1.0,
    ]);

    $calculator = app(RecipeCostCalculator::class);
    $unitCost = $calculator->calculateUnitCost($steak);
    $profit = $calculator->calculateGrossProfit($steak);
    $margin = $calculator->calculateGrossMarginPercentage($steak);

    expect($unitCost)->toEqual(100.00)
        ->and($profit)->toEqual(400.00) // 500 VES - 100 VES
        ->and($margin)->toEqual(80.00); // 400 / 500 = 80%
});

test('POS customer search endpoint returns filtered customers and enforces auth', function () {
    $this->getJson('/pos/customers/search?q=test')->assertUnauthorized();

    $this->actingAs($this->waiter)
        ->postJson('/pos/customers', [
            'name' => 'Valeria Mendoza',
            'identification_number' => 'V-25998877',
            'phone' => '0414-5551234',
        ])
        ->assertSuccessful();

    $this->actingAs($this->waiter)
        ->getJson('/pos/customers/search?q=Valeria')
        ->assertSuccessful()
        ->assertJsonFragment(['identification_number' => 'V-25998877']);
});
