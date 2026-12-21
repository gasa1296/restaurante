<?php

use App\Models\Area;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\RawMaterial;
use App\Models\User;
use Database\Seeders\AreasAndTablesSeeder;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);

    $this->admin = User::where('email', 'admin@restaurant.com')->first();
});

test('areas CRUD works in admin inertia panel', function () {
    $this->actingAs($this->admin)
        ->get('/admin/areas')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Areas/Index'));

    $this->actingAs($this->admin)
        ->post('/admin/areas', [
            'name' => 'Terraza VIP',
            'sort_order' => 5,
            'is_active' => true,
        ])
        ->assertRedirect('/admin/areas');

    $area = Area::where('name', 'Terraza VIP')->firstOrFail();

    $this->actingAs($this->admin)
        ->put("/admin/areas/{$area->id}", [
            'name' => 'Terraza Rooftop',
            'sort_order' => 6,
            'is_active' => false,
        ])
        ->assertRedirect('/admin/areas');

    expect($area->fresh()->name)->toBe('Terraza Rooftop')
        ->and($area->fresh()->is_active)->toBeFalse();

    $this->actingAs($this->admin)
        ->delete("/admin/areas/{$area->id}")
        ->assertRedirect('/admin/areas');

    expect(Area::find($area->id))->toBeNull();
});

test('dining tables CRUD and active order delete protection work in admin panel', function () {
    $area = Area::first();

    $this->actingAs($this->admin)
        ->get('/admin/dining-tables')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/DiningTables/Index'));

    $this->actingAs($this->admin)
        ->post('/admin/dining-tables', [
            'area_id' => $area->id,
            'identifier' => 'VIP-99',
            'capacity' => 6,
            'status' => DiningTable::STATUS_AVAILABLE,
            'position_x' => 10,
            'position_y' => 20,
        ])
        ->assertRedirect('/admin/dining-tables');

    $table = DiningTable::where('identifier', 'VIP-99')->firstOrFail();

    // Create an active order on this table; delete must be forbidden
    $order = Order::create([
        'dining_table_id' => $table->id,
        'user_id' => $this->admin->id,
        'code' => 'ORD-TBL-LOCK',
        'type' => Order::TYPE_DINE_IN,
        'status' => Order::STATUS_ACTIVE,
        'diners_count' => 2,
        'opened_at' => now(),
    ]);

    $this->actingAs($this->admin)
        ->delete("/admin/dining-tables/{$table->id}")
        ->assertForbidden();

    $order->delete();

    $this->actingAs($this->admin)
        ->delete("/admin/dining-tables/{$table->id}")
        ->assertRedirect('/admin/dining-tables');

    expect(DiningTable::find($table->id))->toBeNull();
});

test('customers CRUD, unique RIF, and invoice delete protection work in admin panel', function () {
    $this->actingAs($this->admin)
        ->get('/admin/customers')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Customers/Index'));

    $this->actingAs($this->admin)
        ->post('/admin/customers', [
            'name' => 'Cliente Nuevo C.A.',
            'identification_number' => 'J-99887766-1',
            'phone' => '0414-1234567',
            'email' => 'nuevo@cliente.com',
            'address' => 'Caracas',
        ])
        ->assertRedirect('/admin/customers');

    $customer = Customer::where('identification_number', 'J-99887766-1')->firstOrFail();

    $this->actingAs($this->admin)
        ->get("/admin/customers/{$customer->id}")
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Customers/Show'));

    // Duplicate RIF must fail validation
    $this->actingAs($this->admin)
        ->post('/admin/customers', [
            'name' => 'Otro Cliente',
            'identification_number' => 'J-99887766-1',
        ])
        ->assertSessionHasErrors('identification_number');

    // Attach invoice -> delete must be blocked by policy
    $order = Order::create([
        'user_id' => $this->admin->id,
        'customer_id' => $customer->id,
        'code' => 'ORD-CUST-1',
        'type' => Order::TYPE_TAKEAWAY,
        'status' => Order::STATUS_PAID,
        'subtotal' => 50,
        'tax' => 8,
        'total' => 50,
        'opened_at' => now(),
        'closed_at' => now(),
    ]);

    Invoice::create([
        'order_id' => $order->id,
        'customer_id' => $customer->id,
        'invoice_number' => 'FAC-CUST-01',
        'payment_method' => Invoice::METHOD_CASH,
        'subtotal' => 50,
        'tax' => 8,
        'total' => 50,
        'received_amount' => 50,
        'change_amount' => 0,
    ]);

    $this->actingAs($this->admin)
        ->delete("/admin/customers/{$customer->id}")
        ->assertForbidden();
});

test('categories and raw materials CRUD work in admin panel', function () {
    $this->actingAs($this->admin)
        ->post('/admin/categories', [
            'name' => 'Postres',
            'station' => 'kitchen',
            'icon' => '🍰',
            'color' => 'amber',
            'sort_order' => 10,
            'is_active' => true,
        ])
        ->assertRedirect('/admin/categories');

    $category = Category::where('name', 'Postres')->firstOrFail();
    expect($category->station)->toBe('kitchen');

    $this->actingAs($this->admin)
        ->post('/admin/raw-materials', [
            'name' => 'Azúcar Refinada',
            'code' => 'RM-AZUCAR',
            'unit_of_measure' => 'kg',
            'current_stock' => 25.5,
            'minimum_stock' => 5.0,
            'average_cost' => 45.0,
            'is_active' => true,
        ])
        ->assertRedirect('/admin/raw-materials');

    $material = RawMaterial::where('code', 'RM-AZUCAR')->firstOrFail();
    expect((float) $material->current_stock)->toEqual(25.5);
});

test('orders CRUD blocks updating or deleting paid orders', function () {
    $paidOrder = Order::create([
        'user_id' => $this->admin->id,
        'code' => 'ORD-PAID-LOCK',
        'type' => Order::TYPE_TAKEAWAY,
        'status' => Order::STATUS_PAID,
        'diners_count' => 1,
        'subtotal' => 100,
        'tax' => 16,
        'total' => 100,
        'opened_at' => now(),
        'closed_at' => now(),
    ]);

    $this->actingAs($this->admin)
        ->get("/admin/orders/{$paidOrder->id}/edit")
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->delete("/admin/orders/{$paidOrder->id}")
        ->assertForbidden();
});

test('exchange rates page lists rates and sync endpoint updates rates', function () {
    Http::fake([
        'https://ve.dolarapi.com/v1/dolares/oficial' => Http::response(['promedio' => 52.34], 200),
        'https://ve.dolarapi.com/v1/euros/oficial' => Http::response(['promedio' => 56.78], 200),
    ]);

    $this->actingAs($this->admin)
        ->get('/admin/exchange-rates')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/ExchangeRates/Index'));

    $this->actingAs($this->admin)
        ->post('/admin/exchange-rates/sync')
        ->assertRedirect()
        ->assertSessionHas('success');

    expect((float) ExchangeRate::where('currency', 'USD')->latest('id')->first()->rate)->toEqual(52.34)
        ->and((float) ExchangeRate::where('currency', 'EUR')->latest('id')->first()->rate)->toEqual(56.78);
});
