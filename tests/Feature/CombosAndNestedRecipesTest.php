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

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);

    $this->cashier = User::where('email', 'cajero@restaurant.com')->first();
    $this->waiter = User::where('email', 'mesero@restaurant.com')->first();
    $this->shift = app(OpenCashShiftAction::class)->execute($this->cashier, 1000.0);
});

test('simple product without recipe deducts stock directly upon payment', function () {
    // 1. Create a simple product with initial stock
    $beerProduct = Product::create([
        'category_id' => 1,
        'name' => 'Cerveza Artesanal Botella',
        'sku' => 'PROD-BEER-BOTTLE',
        'price' => 5.00,
        'cost' => 2.50,
        'current_stock' => 50.0,
        'station' => 'bar',
        'inventory_type' => Product::TYPE_SIMPLE,
        'is_active' => true,
    ]);

    expect($beerProduct->getCurrentStock())->toEqual(50.0);

    // 2. Create order, add item, and pay
    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);
    app(AddOrderItemAction::class)->execute($order, $beerProduct, 4);

    $paymentAction = app(ProcessPaymentAction::class);
    $paymentAction->execute(
        order: $order,
        paymentMethod: 'cash',
        amount: $order->fresh()->total,
        cashier: $this->cashier,
        payload: [
            'customer_name' => 'Comprador Cerveza',
            'customer_identification' => 'V-12312312',
            'received_amount' => 50.0,
        ]
    );

    // 3. Verify product stock deducted by 4
    $beerProduct->refresh();
    expect((float) $beerProduct->current_stock)->toEqual(46.0);
});

test('combo product with nested sub-products recursively deducts raw materials and computes unit cost', function () {
    // We have:
    // - Burger (has recipe with RM-BEEF, RM-BUN, etc.)
    // - Coke (direct sale product with current_stock)
    $burger = Product::where('sku', 'PROD-CLSC-BURGER')->first();
    $coke = Product::where('sku', 'PROD-COCA')->first();

    // Check burger's meat raw material
    $meatMaterial = RawMaterial::where('code', 'RM-BEEF')->first();
    $initialMeatStock = (float) $meatMaterial->current_stock; // 50.0 kg, 0.18 kg per burger
    $initialCokeStock = (float) $coke->current_stock; // 96.0

    // Create a "Combo Burger + Coca" product
    $combo = Product::create([
        'category_id' => 1,
        'name' => 'Combo Burger Clásica + Coca Cola',
        'sku' => 'COMBO-BURGER-COCA',
        'price' => 190.00,
        'station' => 'kitchen',
        'inventory_type' => Product::TYPE_COMPOUND,
        'is_active' => true,
    ]);

    // Recipe of Combo: 1x Burger (product), 1x Coke (product)
    Recipe::create([
        'product_id' => $combo->id,
        'ingredient_type' => 'product',
        'ingredient_id' => $burger->id,
        'quantity' => 1,
        'yield_factor' => 1.0,
    ]);
    Recipe::create([
        'product_id' => $combo->id,
        'ingredient_type' => 'product',
        'ingredient_id' => $coke->id,
        'quantity' => 1,
        'yield_factor' => 1.0,
    ]);

    // Test unit cost calculation of Combo
    $calculator = app(RecipeCostCalculator::class);
    $comboUnitCost = $calculator->calculateUnitCost($combo);
    $burgerCost = $calculator->calculateUnitCost($burger);
    $cokeCost = $calculator->calculateUnitCost($coke);

    expect(round($comboUnitCost, 2))->toEqual(round($burgerCost + $cokeCost, 2));

    // Test recursive deduction
    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);
    app(AddOrderItemAction::class)->execute($order, $combo, 2); // 2 Combos

    $paymentAction = app(ProcessPaymentAction::class);
    $paymentAction->execute(
        order: $order,
        paymentMethod: 'cash',
        amount: $order->fresh()->total,
        cashier: $this->cashier,
        payload: [
            'customer_name' => 'Cliente Combo',
            'customer_identification' => 'V-22334455',
            'received_amount' => 500.0,
        ]
    );

    // 2 Combos -> 2 Burgers -> 2 * 0.18 kg carne = 0.36 kg carne deducted
    $meatMaterial->refresh();
    expect(round((float) $meatMaterial->current_stock, 3))->toEqual(round($initialMeatStock - 0.36, 3));

    // 2 Combos -> 2 Cokes -> 2 cans deducted
    $coke->refresh();
    expect(round((float) $coke->current_stock, 1))->toEqual(round($initialCokeStock - 2.0, 1));
});
