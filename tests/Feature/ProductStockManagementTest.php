<?php

use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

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

    // 1. Admin can update current_stock in EditProduct
    Livewire::actingAs($admin)
        ->test(EditProduct::class, ['record' => $coke->getRouteKey()])
        ->fillForm([
            'current_stock' => 150.0,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($coke->fresh()->getCurrentStock())->toEqual(150.0);

    // 2. Manager (Encargado) can update current_stock in EditProduct and via table action
    Livewire::actingAs($manager)
        ->test(EditProduct::class, ['record' => $coke->getRouteKey()])
        ->fillForm([
            'current_stock' => 180.0,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($coke->fresh()->getCurrentStock())->toEqual(180.0);

    Livewire::actingAs($manager)
        ->test(ListProducts::class)
        ->callTableAction('update_stock', $coke, data: [
            'current_stock' => 210.0,
        ])
        ->assertHasNoTableActionErrors();

    expect($coke->fresh()->getCurrentStock())->toEqual(210.0);

    // 3. Cashier lacks catalog.manage and is denied access to EditProduct by ProductPolicy
    Livewire::actingAs($cashier)
        ->test(EditProduct::class, ['record' => $coke->getRouteKey()])
        ->assertForbidden();

    // 4. A user with catalog.manage (but without inventory.adjust-stock) sees current_stock disabled
    $catalogEditor = User::factory()->create(['is_active' => true]);
    $catalogEditor->givePermissionTo('catalog.manage');

    Livewire::actingAs($catalogEditor)
        ->test(EditProduct::class, ['record' => $coke->getRouteKey()])
        ->assertFormFieldIsDisabled('current_stock');

    expect($coke->fresh()->getCurrentStock())->toEqual(210.0);
});

test('settings module in filament configures invoice and report print methods with pdf option', function () {
    $admin = User::where('email', 'admin@restaurant.com')->first();

    expect(Setting::availablePrintMethods())->toEqual(['pdf' => 'PDF'])
        ->and(Setting::getInvoicePrintMethod())->toEqual('pdf')
        ->and(Setting::getReportPrintMethod())->toEqual('pdf');

    $this->actingAs($admin)
        ->get('/admin/settings')
        ->assertSuccessful();

    Livewire::actingAs($admin)
        ->test(ManageSettings::class)
        ->assertFormSet([
            'invoice_print_method' => 'pdf',
            'report_print_method' => 'pdf',
        ])
        ->fillForm([
            'invoice_print_method' => 'pdf',
            'report_print_method' => 'pdf',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(Setting::getInvoicePrintMethod())->toEqual('pdf')
        ->and(Setting::getReportPrintMethod())->toEqual('pdf');
});
