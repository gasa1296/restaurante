<?php

use App\Actions\Billing\ProcessPaymentAction;
use App\Actions\Orders\AddOrderItemAction;
use App\Actions\Orders\CreateOrderAction;
use App\Actions\Shifts\OpenCashShiftAction;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Inventory\RecipeCostCalculator;
use Database\Seeders\AreasAndTablesSeeder;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);

    $this->admin = User::where('email', 'admin@restaurant.com')->first();
    $this->cashier = User::where('email', 'cajero@restaurant.com')->first();
    $this->waiter = User::where('email', 'mesero@restaurant.com')->first();
    $this->shift = app(OpenCashShiftAction::class)->execute($this->cashier, 1000.0);
});

test('a compound product can be composed of multiple products: compound product, simple product, and raw material', function () {
    // 1. Ingredients of 3 different types:
    // a) Compound product: Hamburger (already seeded with recipe)
    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first();
    expect($burger->inventory_type)->toEqual(Product::TYPE_COMPOUND);

    // b) Simple product: Coke
    $coke = Product::where('sku', 'PROD-COCA')->first();
    expect($coke->inventory_type)->toEqual(Product::TYPE_SIMPLE);

    // c) Raw material: Salsa especial / Insumo
    $sauce = Product::create([
        'code' => 'RM-SPECIAL-SAUCE',
        'sku' => 'RM-SPECIAL-SAUCE',
        'name' => 'Salsa Especial de la Casa (Porción)',
        'unit_of_measure' => 'porción',
        'current_stock' => 30.0,
        'minimum_stock' => 5.0,
        'average_cost' => 5.0,
        'cost' => 5.0,
        'inventory_type' => Product::TYPE_RAW_MATERIAL,
        'is_active' => true,
        'price' => 0,
        'station' => 'kitchen',
    ]);

    // 2. Create the Mega Combo (Compound Product)
    $megaCombo = Product::create([
        'category_id' => 1,
        'name' => 'Super Combo Festivo (Burger + Coca + Salsa)',
        'sku' => 'COMBO-SUPER-FEST',
        'price' => 250.00,
        'station' => 'kitchen',
        'inventory_type' => Product::TYPE_COMPOUND,
        'is_active' => true,
    ]);

    // 3. Associate all 3 types to the Mega Combo's recipe:
    // - 1x Burger (compound)
    Recipe::create([
        'product_id' => $megaCombo->id,
        'ingredient_id' => $burger->id,
        'quantity' => 1.0,
        'yield_factor' => 1.0,
    ]);

    // - 1x Coke (simple product)
    Recipe::create([
        'product_id' => $megaCombo->id,
        'ingredient_id' => $coke->id,
        'quantity' => 1.0,
        'yield_factor' => 1.0,
    ]);

    // - 2x Salsa Especial (raw material)
    Recipe::create([
        'product_id' => $megaCombo->id,
        'ingredient_id' => $sauce->id,
        'quantity' => 2.0,
        'yield_factor' => 1.0,
    ]);

    // Verify ingredients collection
    $ingredients = $megaCombo->getIngredients();
    expect($ingredients)->toHaveCount(3);

    // Verify unit cost calculation
    $calculator = app(RecipeCostCalculator::class);
    $burgerCost = $calculator->calculateUnitCost($burger);
    $cokeCost = $calculator->calculateUnitCost($coke);
    $sauceCost = $calculator->calculateUnitCost($sauce);

    $expectedTotalCost = ($burgerCost * 1.0) + ($cokeCost * 1.0) + ($sauceCost * 2.0);
    $comboUnitCost = $calculator->calculateUnitCost($megaCombo);

    expect(round($comboUnitCost, 2))->toEqual(round($expectedTotalCost, 2));

    // Verify theoretical available stock bottleneck calculation
    // Burger theoretical stock is min servings of meat, bun, etc.
    $burgerAvailableStock = $burger->calculateTheoreticalAvailableStock();
    $cokeStock = $coke->getCurrentStock(); // 72 or 96
    $sauceStock = $sauce->getCurrentStock(); // 30 / 2 = 15 servings

    $expectedServings = min(
        floor($burgerAvailableStock / 1.0),
        floor($cokeStock / 1.0),
        floor($sauceStock / 2.0)
    );

    expect($megaCombo->calculateTheoreticalAvailableStock())->toEqual((float) $expectedServings);

    // 4. Order and Pay 2x Mega Combos
    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);
    app(AddOrderItemAction::class)->execute($order, $megaCombo, 2);

    $initialSauceStock = (float) $sauce->fresh()->current_stock;
    $initialCokeStock = (float) $coke->fresh()->current_stock;

    $meat = Product::where('sku', 'RM-BEEF')->first();
    $initialMeatStock = (float) $meat->fresh()->current_stock;

    $paymentAction = app(ProcessPaymentAction::class);
    $paymentAction->execute(
        order: $order,
        paymentMethod: 'cash',
        amount: $order->fresh()->total,
        cashier: $this->cashier,
        payload: [
            'customer_name' => 'Cliente Multiproducto',
            'customer_identification' => 'V-99887766',
            'received_amount' => 600.0,
        ]
    );

    // 5. Verify recursive deductions across all 3 tiers:
    // a) Raw material under compound product (Beef: 2 combos * 1 burger * 0.180 kg = 0.360 kg)
    expect(round((float) $meat->fresh()->current_stock, 3))->toEqual(round($initialMeatStock - 0.360, 3));

    // b) Simple product (Coke: 2 combos * 1 can = 2 cans)
    expect((float) $coke->fresh()->current_stock)->toEqual($initialCokeStock - 2.0);

    // c) Direct raw material (Sauce: 2 combos * 2 portions = 4 portions)
    expect((float) $sauce->fresh()->current_stock)->toEqual($initialSauceStock - 4.0);
});

test('admin product edit manages BOM recipes and recalculates compound cost', function () {
    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first();
    $simpleProduct = Product::where('sku', 'PROD-COCA')->first();

    $this->actingAs($this->admin)
        ->get("/admin/products/{$simpleProduct->id}/edit")
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Form')
            ->where('product.is_compound', false)
            ->has('recipes', 0)
        );

    $this->actingAs($this->admin)
        ->get("/admin/products/{$burger->id}/edit")
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Form')
            ->where('product.is_compound', true)
            ->has('recipes', $burger->recipes()->count())
            ->has('recipe_candidates')
        );

    $extraCheese = RawMaterial::create([
        'name' => 'Queso Cheddar Extra',
        'code' => 'RM-CHEDDAR-EXTRA',
        'unit_of_measure' => 'kg',
        'current_stock' => 10,
        'average_cost' => 100.0,
        'is_active' => true,
    ]);

    $costBefore = (float) $burger->fresh()->cost;

    $this->actingAs($this->admin)
        ->post("/admin/products/{$burger->id}/recipes", [
            'ingredient_id' => $extraCheese->id,
            'quantity' => 0.1,
            'yield_factor' => 1.0,
        ])
        ->assertRedirect();

    $burger->refresh();
    expect((float) $burger->cost)->toBeGreaterThan($costBefore);

    $this->actingAs($this->admin)
        ->post("/admin/products/{$burger->id}/recipes", [
            'ingredient_id' => $burger->id,
            'quantity' => 1.0,
            'yield_factor' => 1.0,
        ])
        ->assertSessionHasErrors('ingredient_id');

    $addedRecipe = Recipe::where('product_id', $burger->id)
        ->where('ingredient_id', $extraCheese->id)
        ->firstOrFail();

    $this->actingAs($this->admin)
        ->delete("/admin/products/{$burger->id}/recipes/{$addedRecipe->id}")
        ->assertRedirect();

    expect(round((float) $burger->fresh()->cost, 2))->toEqual(round($costBefore, 2));
});
