<?php

use App\Actions\Inventory\DeductInventoryForOrderAction;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\User;
use App\Services\Inventory\RecipeCostCalculator;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);
});

test('theoretical stock for compound product depends dynamically on ingredients', function () {
    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first();
    expect($burger)->not->toBeNull();

    $initialStock = $burger->getCurrentStock();
    expect($initialStock)->toBeGreaterThan(0);

    // Initial stock is limited by the minimum available ingredient:
    // Beef: 50kg / 0.18 = 277
    // Bun: 120 / 1 = 120
    // Lettuce: 30 / 0.20 = 150
    // Therefore theoretical stock should be 120
    expect($initialStock)->toEqual(120.0);

    // Reduce buns to 10
    $bun = RawMaterial::where('code', 'RM-BUN')->first();
    $bun->update(['current_stock' => 10]);

    // Now theoretical stock must be 10!
    expect($burger->calculateTheoreticalAvailableStock())->toEqual(10.0);
    expect($burger->getCurrentStock())->toEqual(10.0);
});

test('recipe cost calculator computes accurate unit cost and margin', function () {
    $calculator = new RecipeCostCalculator;
    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first();

    $unitCost = $calculator->calculateUnitCost($burger);
    expect($unitCost)->toBeGreaterThan(0);

    // 0.18*120 (21.6) + 1*8 (8) + 0.04*160 (6.4) + 0.04*35 (1.4) + 0.2*15 (3) = 40.40
    expect($unitCost)->toEqual(40.4);

    $margin = $calculator->calculateGrossMarginPercentage($burger);
    // Price = 165, Cost = 40.4, Profit = 124.6, Margin = (124.6/165)*100 = 75.52%
    expect($margin)->toEqual(75.52);
});

test('purchasing inventory updates weighted average cost and stock directly', function () {
    $beef = RawMaterial::where('code', 'RM-BEEF')->first();

    // Initial: stock = 50, cost = 120
    // Buy 50kg at 150/kg
    // New CPP = (50*120 + 50*150) / 100 = (6000 + 7500) / 100 = 135
    $newCost = $beef->calculateWeightedAverageCost(50.0, 150.0);
    $beef->updateStock(50.0, $newCost);

    $beef->refresh();
    expect($beef->getCurrentStock())->toEqual(100.0);
    expect($beef->getAverageCost())->toEqual(135.0);
});

test('deducting inventory for an order reduces ingredients for compound products and direct stock for simple products', function () {
    $deductAction = app(DeductInventoryForOrderAction::class);
    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first();
    $coke = Product::where('sku', 'PROD-COCA')->first();
    $admin = User::where('email', 'admin@restaurant.com')->first();

    $bun = RawMaterial::where('code', 'RM-BUN')->first();
    $initialBunStock = $bun->getCurrentStock(); // 120
    $initialCokeStock = $coke->getCurrentStock(); // 96

    $orderItems = collect([
        ['product' => $burger, 'quantity' => 5],
        ['product' => $coke, 'quantity' => 3],
    ]);

    $deductAction->execute($orderItems, $admin, orderId: 99);

    $bun->refresh();
    $coke->refresh();

    // 5 burgers * 1 bun each = 5 buns deducted
    expect($bun->getCurrentStock())->toEqual($initialBunStock - 5);
    // 3 cokes deducted directly
    expect($coke->getCurrentStock())->toEqual($initialCokeStock - 3);
});

test('direct stock adjustment updates current stock directly', function () {
    $lettuce = RawMaterial::where('code', 'RM-LETTUCE')->first();

    // Current stock is 30. Actual count reveals 25 (5 units missing / shrinkage)
    $lettuce->updateStock(-5.0, $lettuce->getAverageCost());

    $lettuce->refresh();
    expect($lettuce->getCurrentStock())->toEqual(25.0);
});

test('admin products table renders successfully with all columns and calculations', function () {
    $admin = User::where('email', 'admin@restaurant.com')->first();
    $response = $this->actingAs($admin)->get('/admin/products');

    $response->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Products/Index')
            ->has('products.data')
            ->has('products.data.0', fn ($row) => $row
                ->hasAll([
                    'id',
                    'name',
                    'sku',
                    'price',
                    'price_ves',
                    'price_usd',
                    'price_eur',
                    'calculated_cost',
                    'gross_profit',
                    'gross_margin',
                    'available_stock',
                ])
                ->etc()
            )
        );
});

test('raw material creation with code automatically populates sku and creates unified product', function () {
    $material = RawMaterial::create([
        'code' => 'RM-TEST-BEEF',
        'name' => 'Carne Molida Test',
        'unit_of_measure' => 'kg',
        'current_stock' => 50.0,
        'minimum_stock' => 10.0,
        'average_cost' => 120.0,
        'is_active' => true,
    ]);

    expect($material->id)->toBeGreaterThan(0)
        ->and($material->sku)->toEqual('RM-TEST-BEEF')
        ->and($material->code)->toEqual('RM-TEST-BEEF')
        ->and($material->inventory_type)->toEqual(Product::TYPE_RAW_MATERIAL)
        ->and($material->cost)->toEqual(120.0);

    // Verify it is retrievable via Product model as well
    $product = Product::where('sku', 'RM-TEST-BEEF')->first();
    expect($product)->not->toBeNull()
        ->and($product->name)->toEqual('Carne Molida Test');
});
