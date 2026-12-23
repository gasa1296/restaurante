<?php

use App\Actions\Orders\CreateOrderAction;
use App\Models\DiningTable;
use App\Models\Order;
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

    $this->waiter = User::where('email', 'mesero@restaurant.com')->first();
    $this->cook = User::where('email', 'cocinero@restaurant.com')->first();
    $this->bartender = User::where('email', 'bartender@restaurant.com')->first();
    $this->cashier = User::where('email', 'cajero@restaurant.com')->first();
    $this->admin = User::where('email', 'admin@restaurant.com')->first();
});

test('unauthenticated users are redirected to login', function () {
    $this->get('/pos')->assertRedirect('/login');
    $this->get('/kds/kitchen')->assertRedirect('/login');
    $this->get('/kds/bar')->assertRedirect('/login');
    $this->get('/cashier/shift/current')->assertRedirect('/login');
    $this->get('/admin')->assertRedirect('/login');
});

test('waiter can access POS but is forbidden from KDS, cashier module and admin', function () {
    $this->actingAs($this->waiter);

    // Can access POS
    $this->get('/pos')->assertSuccessful();

    // Forbidden from KDS stations
    $this->get('/kds/kitchen')->assertForbidden();
    $this->get('/kds/bar')->assertForbidden();

    // Forbidden from Cashier API
    $this->get('/cashier/shift/current')->assertForbidden();

    // Forbidden from Admin panel
    $this->get('/admin')->assertForbidden();
});

test('waiter cannot prebill or charge orders', function () {
    $this->actingAs($this->waiter);
    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);

    // Screen-only prebill review attempt by waiter returns 403
    $this->getJson("/pos/orders/{$order->id}/prebill-review")->assertForbidden();

    // Printable prebill route is removed (SENIAT Prov. 0071 / 00093)
    $this->get("/pos/orders/{$order->id}/prebill/print")->assertNotFound();

    // Charge attempt by waiter returns 403
    $this->post("/pos/orders/{$order->id}/charge", [
        'payment_method' => 'cash',
        'customer_name' => 'Cliente',
        'customer_identification' => 'V-111111',
    ])->assertForbidden();
});

test('cook can only access kitchen KDS and bartender can only access bar KDS', function () {
    // Cook
    $this->actingAs($this->cook);
    $this->get('/kds/kitchen')->assertSuccessful();
    $this->get('/kds/bar')->assertForbidden();
    $this->get('/pos')->assertForbidden();
    $this->get('/cashier/shift/current')->assertForbidden();
    $this->get('/admin')->assertForbidden();

    // Bartender
    $this->actingAs($this->bartender);
    $this->get('/kds/bar')->assertSuccessful();
    $this->get('/kds/kitchen')->assertForbidden();
    $this->get('/pos')->assertForbidden();
    $this->get('/cashier/shift/current')->assertForbidden();
    $this->get('/admin')->assertForbidden();
});

test('cashier can access POS and cashier endpoints but not admin', function () {
    $this->actingAs($this->cashier);
    $this->get('/pos')->assertSuccessful();
    $this->getJson('/cashier/shift/current')->assertSuccessful();
    $this->get('/admin')->assertForbidden();
});

test('admin has full access across all stations and modules', function () {
    $this->actingAs($this->admin);
    $this->get('/pos')->assertSuccessful();
    $this->get('/kds/kitchen')->assertSuccessful();
    $this->get('/kds/bar')->assertSuccessful();
    $this->getJson('/cashier/shift/current')->assertSuccessful();
    $this->get('/admin')->assertSuccessful();
});

test('PIN verification validates user PIN code correctly', function () {
    $this->actingAs($this->waiter);

    // In RolesAndPermissionsSeeder, mesero pin is '4444'
    $validResponse = $this->postJson('/pos/verify-pin', ['pin' => '4444']);
    $validResponse->assertSuccessful();
    expect($validResponse->json('valid'))->toBeTrue();

    // Wrong pin
    $invalidResponse = $this->postJson('/pos/verify-pin', ['pin' => '9999']);
    $invalidResponse->assertSuccessful();
    expect($invalidResponse->json('valid'))->toBeFalse();

    // Supervisor / Admin PIN (1111) also authorizes
    $supervisorResponse = $this->postJson('/pos/verify-pin', ['pin' => '1111']);
    $supervisorResponse->assertSuccessful();
    expect($supervisorResponse->json('valid'))->toBeTrue();
});
