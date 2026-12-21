<?php

use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);
});

test('admin and manager can update product stock directly in products panel', function () {
    $admin = User::where('email', 'admin@restaurant.com')->first();
    $manager = User::where('email', 'encargado@restaurant.com')->first();
    $cashier = User::where('email', 'cajero@restaurant.com')->first();
    $coke = Product::where('sku', 'PROD-COCA')->first();

    $productPayload = fn (float $stock): array => [
        'category_id' => $coke->category_id,
        'name' => $coke->name,
        'sku' => $coke->sku,
        'price' => (float) $coke->price,
        'currency' => $coke->currency ?: 'VES',
        'cost' => (float) $coke->cost,
        'tax_rate' => (float) $coke->tax_rate,
        'inventory_type' => $coke->inventory_type,
        'station' => $coke->station,
        'unit_of_measure' => $coke->getUnitOfMeasure(),
        'minimum_stock' => (float) $coke->minimum_stock,
        'current_stock' => $stock,
        'is_active' => $coke->is_active,
        'allow_notes' => $coke->allow_notes,
    ];

    // 1. Admin can update current_stock via Product update
    $this->actingAs($admin)
        ->put("/admin/products/{$coke->id}", $productPayload(150.0))
        ->assertRedirect();

    expect($coke->fresh()->getCurrentStock())->toEqual(150.0);

    // 2. Manager (Encargado) can update current_stock via edit form and quick stock action
    $this->actingAs($manager)
        ->put("/admin/products/{$coke->id}", $productPayload(180.0))
        ->assertRedirect();

    expect($coke->fresh()->getCurrentStock())->toEqual(180.0);

    $this->actingAs($manager)
        ->patch("/admin/products/{$coke->id}/stock", [
            'current_stock' => 210.0,
        ])
        ->assertRedirect();

    expect($coke->fresh()->getCurrentStock())->toEqual(210.0);

    // 3. Cashier lacks access to admin panel and Product edit/stock endpoints
    $this->actingAs($cashier)
        ->get("/admin/products/{$coke->id}/edit")
        ->assertForbidden();

    $this->actingAs($cashier)
        ->patch("/admin/products/{$coke->id}/stock", ['current_stock' => 999.0])
        ->assertForbidden();

    // 4. Manager without inventory.adjust-stock cannot adjust stock
    $manager->revokePermissionTo('inventory.adjust-stock');
    $restrictedManager = User::factory()->create(['is_active' => true]);
    $restrictedManager->assignRole('manager');
    // Remove permission from role temporarily for this test
    $role = Role::findByName('manager', 'web');
    $role->revokePermissionTo('inventory.adjust-stock');

    $this->actingAs($restrictedManager->fresh())
        ->get("/admin/products/{$coke->id}/edit")
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can_adjust_stock', false)
        );

    $this->actingAs($restrictedManager->fresh())
        ->put("/admin/products/{$coke->id}", $productPayload(500.0))
        ->assertRedirect();

    expect($coke->fresh()->getCurrentStock())->toEqual(210.0);

    $this->actingAs($restrictedManager->fresh())
        ->patch("/admin/products/{$coke->id}/stock", ['current_stock' => 500.0])
        ->assertForbidden();
});

test('settings module in admin panel configures invoice and report print methods with pdf option', function () {
    $admin = User::where('email', 'admin@restaurant.com')->first();

    expect(Setting::availablePrintMethods())->toEqual(['pdf' => 'PDF'])
        ->and(Setting::getInvoicePrintMethod())->toEqual('pdf')
        ->and(Setting::getReportPrintMethod())->toEqual('pdf');

    $this->actingAs($admin)
        ->get('/admin/settings')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Settings/Edit')
            ->where('settings.invoice_print_method', 'pdf')
            ->where('settings.report_print_method', 'pdf')
        );

    $this->actingAs($admin)
        ->put('/admin/settings', [
            'issuer_business_name' => 'RESTAURANT PRO GOURMET, C.A.',
            'issuer_rif' => 'J-41234567-8',
            'issuer_address' => 'Av. Principal de Las Mercedes',
            'issuer_phone' => '0212-9910000',
            'fiscal_machine_serial' => 'Z1B8094512',
            'seniat_providence' => 'Providencia Administrativa SENIAT N° SNAT/2011/00071',
            'invoice_print_method' => 'pdf',
            'report_print_method' => 'pdf',
        ])
        ->assertRedirect();

    expect(Setting::getInvoicePrintMethod())->toEqual('pdf')
        ->and(Setting::getReportPrintMethod())->toEqual('pdf');
});
