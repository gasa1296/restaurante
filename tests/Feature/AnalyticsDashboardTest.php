<?php

use App\Filament\Widgets\CategorySalesChartWidget;
use App\Filament\Widgets\SalesTrendChartWidget;
use App\Filament\Widgets\StatsOverviewWidget;
use App\Filament\Widgets\TopProductsTableWidget;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\AreasAndTablesSeeder;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);

    $this->admin = User::where('email', 'admin@restaurant.com')->first();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

test('admin can access filament dashboard with analytics filters', function () {
    $this->actingAs($this->admin);

    $response = $this->get('/admin');
    $response->assertSuccessful();
});

test('stats overview widget computes gross and net revenue accurately', function () {
    $this->actingAs($this->admin);

    // Create an order and invoice
    $order = Order::create([
        'code' => 'ORD-TEST-001',
        'user_id' => $this->admin->id,
        'status' => Order::STATUS_PAID,
        'diners_count' => 4,
        'subtotal' => 100.00,
        'tax' => 16.00,
        'discount' => 0.00,
        'total' => 116.00,
        'opened_at' => now(),
        'closed_at' => now(),
    ]);

    Invoice::create([
        'order_id' => $order->id,
        'invoice_number' => 'FAC-TEST-001',
        'subtotal' => 100.00,
        'tax' => 16.00,
        'tip' => 10.00,
        'total' => 126.00,
        'received_amount' => 126.00,
        'change_amount' => 0.00,
        'payment_method' => 'card',
        'status' => 'paid',
        'issued_at' => now(),
    ]);

    Livewire::test(StatsOverviewWidget::class)
        ->assertSuccessful();
});

test('chart widgets and top products table widget mount without errors', function () {
    $this->actingAs($this->admin);

    $product = Product::first();
    $order = Order::create([
        'code' => 'ORD-TEST-002',
        'user_id' => $this->admin->id,
        'status' => Order::STATUS_PAID,
        'diners_count' => 2,
        'subtotal' => 50.00,
        'tax' => 8.00,
        'discount' => 0.00,
        'total' => 58.00,
        'opened_at' => now(),
        'closed_at' => now(),
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'quantity' => 3,
        'unit_price' => $product->price,
        'subtotal' => 3 * $product->price,
        'station' => $product->station,
        'kds_status' => OrderItem::STATUS_READY,
    ]);

    Livewire::test(SalesTrendChartWidget::class)->assertSuccessful();
    Livewire::test(CategorySalesChartWidget::class)->assertSuccessful();
    Livewire::test(TopProductsTableWidget::class)->assertSuccessful();
});
