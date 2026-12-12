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

test('stats overview widget computes gross revenue, orders, and inventory valuation accurately', function () {
    $this->actingAs($this->admin);

    $order = Order::create([
        'code' => 'ORD-TEST-001',
        'user_id' => $this->admin->id,
        'status' => Order::STATUS_PAID,
        'diners_count' => 4,
        'subtotal' => 116.00,
        'tax' => 16.00,
        'discount' => 0.00,
        'total' => 116.00,
        'opened_at' => now(),
        'closed_at' => now(),
    ]);

    Invoice::create([
        'order_id' => $order->id,
        'invoice_number' => 'FAC-TEST-001',
        'subtotal' => 116.00,
        'tax' => 16.00,
        'tip' => 10.00,
        'total' => 126.00,
        'received_amount' => 126.00,
        'change_amount' => 0.00,
        'payment_method' => Invoice::METHOD_CARD,
        'customer_name' => 'Cliente Analítica',
        'customer_identification' => 'V-12345678',
    ]);

    Livewire::test(StatsOverviewWidget::class, ['lazy' => false])
        ->assertSuccessful()
        ->assertSee('Ventas Brutas')
        ->assertSee('Bs. 126.00')
        ->assertSee('1 órdenes cerradas en el periodo')
        ->assertSee('Valoración Inventario (CPP)');
});

test('chart widgets and top products table widget render real data without SQL or lazy loading errors', function () {
    $this->actingAs($this->admin);

    $product = Product::where('inventory_type', '!=', Product::TYPE_RAW_MATERIAL)->first();
    $order = Order::create([
        'code' => 'ORD-TEST-002',
        'user_id' => $this->admin->id,
        'status' => Order::STATUS_PAID,
        'diners_count' => 2,
        'subtotal' => round($product->price * 3, 2),
        'tax' => 0.00,
        'discount' => 0.00,
        'total' => round($product->price * 3, 2),
        'opened_at' => now(),
        'closed_at' => now(),
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'quantity' => 3,
        'unit_price' => $product->price,
        'subtotal' => round($product->price * 3, 2),
        'station' => $product->station,
        'kds_status' => OrderItem::STATUS_READY,
    ]);

    Invoice::create([
        'order_id' => $order->id,
        'invoice_number' => 'FAC-TEST-002',
        'subtotal' => $order->subtotal,
        'tax' => 0.00,
        'tip' => 0.00,
        'total' => $order->total,
        'received_amount' => $order->total,
        'change_amount' => 0.00,
        'payment_method' => Invoice::METHOD_CASH,
        'customer_name' => 'Cliente Gráfico',
        'customer_identification' => 'V-87654321',
    ]);

    Livewire::test(SalesTrendChartWidget::class, ['lazy' => false])
        ->assertSuccessful();

    Livewire::test(CategorySalesChartWidget::class, ['lazy' => false])
        ->assertSuccessful();

    Livewire::test(TopProductsTableWidget::class, ['lazy' => false])
        ->assertSuccessful()
        ->assertSee($product->name);
});
