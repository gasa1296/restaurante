<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CashShiftController;
use App\Http\Controllers\KdsController;
use App\Http\Controllers\PosController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/pos')->name('home');

// Authentication Routes
Route::get('/login', [AuthController::class, 'showLogin'])->middleware('guest')->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware(['guest', 'throttle:login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// POS (Point of Sale) Routes
Route::prefix('pos')->name('pos.')->middleware(['auth', 'module:pos'])->group(function () {
    Route::get('/', [PosController::class, 'index'])->name('index');
    Route::post('/orders', [PosController::class, 'createOrder'])->name('orders.create');
    Route::post('/orders/{order}/items', [PosController::class, 'addItem'])->name('orders.add-item');
    Route::delete('/orders/{order}/items/{item}', [PosController::class, 'removeItem'])->name('orders.remove-item');
    Route::post('/orders/{order}/dispatch', [PosController::class, 'dispatchOrder'])->name('orders.dispatch');
    Route::post('/orders/{order}/prebill', [PosController::class, 'prebill'])->name('orders.prebill');
    Route::get('/orders/{order}/prebill/print', [PosController::class, 'printPrebill'])->name('orders.prebill.print');
    Route::post('/orders/{order}/charge', [PosController::class, 'charge'])->name('orders.charge');
    Route::get('/invoices/{invoice}/print', [PosController::class, 'printInvoice'])->name('invoices.print');
    Route::post('/orders/{order}/items/{item}/deliver', [PosController::class, 'deliverItem'])->name('orders.deliver-item');
    Route::post('/orders/{order}/deliver-ready', [PosController::class, 'deliverAllReadyItems'])->name('orders.deliver-ready');
    Route::get('/customers/search', [PosController::class, 'searchCustomers'])->name('customers.search');
    Route::post('/customers', [PosController::class, 'storeCustomer'])->name('customers.store');
    Route::post('/verify-pin', [PosController::class, 'verifyPin'])->middleware('throttle:pos-pin')->name('verify-pin');
});

// KDS (Kitchen Display System) Routes
Route::prefix('kds')->name('kds.')->middleware(['auth'])->group(function () {
    Route::get('/kitchen', [KdsController::class, 'kitchen'])->name('kitchen')->middleware('module:kds_kitchen');
    Route::get('/bar', [KdsController::class, 'bar'])->name('bar')->middleware('module:kds_bar');
    Route::patch('/items/{item}/status', [KdsController::class, 'updateItemStatus'])->middleware('module:kds_any')->name('items.status');
    Route::post('/orders/{order}/bump/{station}', [KdsController::class, 'bumpOrder'])
        ->whereIn('station', ['kitchen', 'bar'])
        ->middleware('module:kds_any')
        ->name('orders.bump');
});

// Cash Management (Caja) Routes
Route::prefix('cashier')->name('cashier.')->middleware(['auth', 'module:cashier'])->group(function () {
    Route::get('/shift/current', [CashShiftController::class, 'current'])->name('shift.current');
    Route::post('/shift/open', [CashShiftController::class, 'open'])->name('shift.open');
    Route::post('/shift/movement', [CashShiftController::class, 'movement'])->name('shift.movement');
    Route::post('/shift/close', [CashShiftController::class, 'close'])->name('shift.close');
    Route::get('/shift/{shift}/summary', [CashShiftController::class, 'summary'])->name('shift.summary');
});

require __DIR__.'/admin.php';
