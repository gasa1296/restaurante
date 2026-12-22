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

test('admin products index only lists direct and compound products and ignores raw material filter', function () {
    $admin = User::where('email', 'admin@restaurant.com')->first();
    $expectedCatalogCount = Product::whereIn('inventory_type', Product::CATALOG_TYPES)->count();

    expect(RawMaterial::count())->toBeGreaterThan(0)
        ->and($expectedCatalogCount)->toBeGreaterThan(0);

    $this->actingAs($admin)
        ->get('/admin/products?per_page=50')
        ->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Products/Index')
            ->has('products.data', $expectedCatalogCount)
            ->where('products.data', fn ($rows) => collect($rows)->every(
                fn ($row) => in_array($row['inventory_type'], Product::CATALOG_TYPES, true)
            ))
        );

    $this->actingAs($admin)
        ->get('/admin/products?inventory_type=raw_material&per_page=50')
        ->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Products/Index')
            ->where('filters.inventory_type', '')
            ->has('products.data', $expectedCatalogCount)
            ->where('products.data', fn ($rows) => collect($rows)->every(
                fn ($row) => $row['inventory_type'] !== Product::TYPE_RAW_MATERIAL
            ))
        );

    $expectedSimpleCount = Product::where('inventory_type', Product::TYPE_SIMPLE)->count();
    $this->actingAs($admin)
        ->get('/admin/products?inventory_type=simple_product&per_page=50')
        ->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters.inventory_type', Product::TYPE_SIMPLE)
            ->has('products.data', $expectedSimpleCount)
            ->where('products.data', fn ($rows) => collect($rows)->every(
                fn ($row) => $row['inventory_type'] === Product::TYPE_SIMPLE
            ))
        );

    $expectedCompoundCount = Product::where('inventory_type', Product::TYPE_COMPOUND)->count();
    $this->actingAs($admin)
        ->get('/admin/products?inventory_type=compound_product&per_page=50')
        ->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters.inventory_type', Product::TYPE_COMPOUND)
            ->has('products.data', $expectedCompoundCount)
            ->where('products.data', fn ($rows) => collect($rows)->every(
                fn ($row) => $row['inventory_type'] === Product::TYPE_COMPOUND
            ))
        );
});

test('admin products store and update only allow direct and compound inventory types', function () {
    $admin = User::where('email', 'admin@restaurant.com')->first();

    $basePayload = [
        'category_id' => null,
        'name' => 'Producto Test Directo',
        'sku' => 'TEST-DIRECT-01',
        'price' => 50,
        'currency' => 'VES',
        'cost' => 20,
        'tax_rate' => 16,
        'inventory_type' => Product::TYPE_SIMPLE,
        'station' => Product::STATION_BAR,
        'unit_of_measure' => 'unidad',
        'minimum_stock' => 1,
        'current_stock' => 10,
        'is_active' => true,
        'allow_notes' => true,
    ];

    $this->actingAs($admin)
        ->post('/admin/products', [...$basePayload, 'inventory_type' => Product::TYPE_RAW_MATERIAL, 'sku' => 'TEST-RM-BLOCK'])
        ->assertSessionHasErrors('inventory_type');

    expect(Product::where('sku', 'TEST-RM-BLOCK')->exists())->toBeFalse();

    $this->actingAs($admin)
        ->post('/admin/products', $basePayload)
        ->assertRedirect();

    $simple = Product::where('sku', 'TEST-DIRECT-01')->firstOrFail();
    expect($simple->inventory_type)->toBe(Product::TYPE_SIMPLE);

    $this->actingAs($admin)
        ->post('/admin/products', [
            ...$basePayload,
            'name' => 'Producto Test Compuesto',
            'sku' => 'TEST-COMPOUND-01',
            'inventory_type' => Product::TYPE_COMPOUND,
            'station' => Product::STATION_KITCHEN,
        ])
        ->assertRedirect();

    $compound = Product::where('sku', 'TEST-COMPOUND-01')->firstOrFail();
    expect($compound->inventory_type)->toBe(Product::TYPE_COMPOUND);

    // Reject converting direct product into raw_material
    $this->actingAs($admin)
        ->put("/admin/products/{$simple->id}", [
            ...$basePayload,
            'inventory_type' => Product::TYPE_RAW_MATERIAL,
        ])
        ->assertSessionHasErrors('inventory_type');

    expect($simple->fresh()->inventory_type)->toBe(Product::TYPE_SIMPLE);

    // Allow switching between simple_product and compound_product
    $this->actingAs($admin)
        ->put("/admin/products/{$simple->id}", [
            ...$basePayload,
            'inventory_type' => Product::TYPE_COMPOUND,
        ])
        ->assertRedirect();

    expect($simple->fresh()->inventory_type)->toBe(Product::TYPE_COMPOUND);
});

test('admin products routes reject raw materials with 404 or validation error while keeping them as recipe candidates', function () {
    $admin = User::where('email', 'admin@restaurant.com')->first();
    $rawMaterial = RawMaterial::firstOrFail();
    $originalStock = (float) $rawMaterial->current_stock;
    $originalName = $rawMaterial->name;
    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->firstOrFail();

    $payload = fn (string $inventoryType): array => [
        'category_id' => $rawMaterial->category_id,
        'name' => 'Intento Edición Insumo',
        'sku' => $rawMaterial->sku,
        'price' => 10,
        'currency' => 'VES',
        'cost' => 5,
        'tax_rate' => 16,
        'inventory_type' => $inventoryType,
        'station' => Product::STATION_KITCHEN,
        'unit_of_measure' => $rawMaterial->getUnitOfMeasure(),
        'minimum_stock' => 1,
        'current_stock' => 999,
        'is_active' => true,
        'allow_notes' => false,
    ];

    $this->actingAs($admin)
        ->get("/admin/products/{$rawMaterial->id}/edit")
        ->assertNotFound();

    $this->actingAs($admin)
        ->put("/admin/products/{$rawMaterial->id}", $payload(Product::TYPE_SIMPLE))
        ->assertNotFound();

    $this->actingAs($admin)
        ->put("/admin/products/{$rawMaterial->id}", $payload(Product::TYPE_RAW_MATERIAL))
        ->assertNotFound();

    $this->actingAs($admin)
        ->patch("/admin/products/{$rawMaterial->id}/stock", ['current_stock' => 999])
        ->assertNotFound();

    $this->actingAs($admin)
        ->delete("/admin/products/{$rawMaterial->id}")
        ->assertNotFound();

    $this->actingAs($admin)
        ->delete('/admin/products/bulk-destroy', ['ids' => [$rawMaterial->id]])
        ->assertSessionHasErrors('ids.0');

    $freshRaw = RawMaterial::findOrFail($rawMaterial->id);
    expect($freshRaw->name)->toBe($originalName)
        ->and((float) $freshRaw->current_stock)->toEqual($originalStock)
        ->and($freshRaw->inventory_type)->toBe(Product::TYPE_RAW_MATERIAL);

    // Compound products still receive active raw materials as recipe candidates
    $this->actingAs($admin)
        ->get("/admin/products/{$burger->id}/edit")
        ->assertSuccessful()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Products/Form')
            ->where('recipe_candidates', fn ($candidates) => collect($candidates)->contains(
                fn ($candidate) => $candidate['inventory_type'] === Product::TYPE_RAW_MATERIAL
                    && $candidate['id'] === $rawMaterial->id
            ))
        );
});
