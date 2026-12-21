<?php

use App\Http\Controllers\Admin\AreaController;
use App\Http\Controllers\Admin\CatalogJsonController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DiningTableController;
use App\Http\Controllers\Admin\ExchangeRateController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PrebillController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductRecipeController;
use App\Http\Controllers\Admin\RawMaterialController;
use App\Http\Controllers\Admin\SettingController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'module:admin'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Restaurante & Salón
    Route::delete('/areas/bulk-destroy', [AreaController::class, 'bulkDestroy'])->name('areas.bulk-destroy');
    Route::resource('areas', AreaController::class)->except(['show']);

    Route::delete('/dining-tables/bulk-destroy', [DiningTableController::class, 'bulkDestroy'])->name('dining-tables.bulk-destroy');
    Route::resource('dining-tables', DiningTableController::class)->except(['show']);

    Route::delete('/customers/bulk-destroy', [CustomerController::class, 'bulkDestroy'])->name('customers.bulk-destroy');
    Route::resource('customers', CustomerController::class);

    // Catálogo & Menú
    Route::delete('/categories/bulk-destroy', [CategoryController::class, 'bulkDestroy'])->name('categories.bulk-destroy');
    Route::resource('categories', CategoryController::class)->except(['show']);

    Route::get('/catalog/template', [CatalogJsonController::class, 'template'])->name('catalog.template');
    Route::get('/catalog/export', [CatalogJsonController::class, 'export'])->name('catalog.export');
    Route::post('/catalog/import', [CatalogJsonController::class, 'import'])->name('catalog.import');

    Route::delete('/products/bulk-destroy', [ProductController::class, 'bulkDestroy'])->name('products.bulk-destroy');
    Route::patch('/products/{product}/stock', [ProductController::class, 'updateStock'])->name('products.update-stock');
    Route::resource('products', ProductController::class)->except(['show']);

    Route::post('/products/{product}/recipes', [ProductRecipeController::class, 'store'])->name('products.recipes.store');
    Route::put('/products/{product}/recipes/{recipe}', [ProductRecipeController::class, 'update'])->name('products.recipes.update');
    Route::delete('/products/{product}/recipes/bulk-destroy', [ProductRecipeController::class, 'bulkDestroy'])->name('products.recipes.bulk-destroy');
    Route::delete('/products/{product}/recipes/{recipe}', [ProductRecipeController::class, 'destroy'])->name('products.recipes.destroy');

    Route::delete('/raw-materials/bulk-destroy', [RawMaterialController::class, 'bulkDestroy'])->name('raw-materials.bulk-destroy');
    Route::resource('raw-materials', RawMaterialController::class)->except(['show']);

    // Ventas & Operaciones
    Route::resource('orders', OrderController::class)->except(['show']);

    // Immutable Fiscal / Prebill Documents
    Route::get('/prebills', [PrebillController::class, 'index'])->name('prebills.index');
    Route::get('/prebills/{prebill}', [PrebillController::class, 'show'])->whereNumber('prebill')->name('prebills.show');

    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');

    // Ajustes & Configuración
    Route::get('/exchange-rates', [ExchangeRateController::class, 'index'])->name('exchange-rates.index');
    Route::post('/exchange-rates/sync', [ExchangeRateController::class, 'sync'])->name('exchange-rates.sync');

    Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
});
