<?php

use App\Actions\Orders\AddOrderItemAction;
use App\Actions\Orders\CreateOrderAction;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\AreasAndTablesSeeder;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);

    $this->waiter = User::where('email', 'mesero@restaurant.com')->first();
});

test('promotional pricing is applied when active and ignored when inactive or expired', function () {
    $product = Product::first();
    $standardPrice = (float) $product->price;

    // Set promo price active now
    $product->update([
        'promotional_price' => $standardPrice - 20.00,
        'promo_starts_at' => now()->subHour(),
        'promo_ends_at' => now()->addHour(),
    ]);

    expect($product->hasActivePromotion())->toBeTrue();
    expect($product->getEffectivePrice())->toEqual($standardPrice - 20.00);

    // Order item gets promo price
    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);
    $item = app(AddOrderItemAction::class)->execute($order, $product, 1);

    expect((float) $item->unit_price)->toEqual($standardPrice - 20.00);

    // Set promo expired
    $product->update([
        'promo_starts_at' => now()->subHours(5),
        'promo_ends_at' => now()->subHour(),
    ]);

    expect($product->hasActivePromotion())->toBeFalse();
    expect($product->getEffectivePrice())->toEqual($standardPrice);
});

test('time-based availability window allows ordering inside window and blocks outside window', function () {
    Carbon::setTestNow('2026-10-15 14:00:00'); // 2:00 PM

    $product = Product::first();
    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);
    $addItemAction = app(AddOrderItemAction::class);

    // 1. Available between 12:00 and 16:00 (currently 14:00 -> Available)
    $product->update([
        'available_from' => '12:00:00',
        'available_to' => '16:00:00',
    ]);

    expect($product->isAvailableNow())->toBeTrue();
    $item = $addItemAction->execute($order, $product, 1);
    expect($item)->not->toBeNull();

    // 2. Available only for breakfast 07:00 to 11:00 (currently 14:00 -> Unavailable)
    $product->update([
        'available_from' => '07:00:00',
        'available_to' => '11:00:00',
    ]);

    expect($product->isAvailableNow())->toBeFalse();

    expect(fn () => $addItemAction->execute($order, $product, 1))
        ->toThrow(InvalidArgumentException::class);

    Carbon::setTestNow(); // Reset mock time
});
