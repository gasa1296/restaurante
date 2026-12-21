<?php

use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\AreasAndTablesSeeder;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);

    $this->admin = User::where('email', 'admin@restaurant.com')->first();
});

test('admin can access inertia dashboard with analytics filters', function () {
    $this->actingAs($this->admin);

    $this->get('/admin')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->where('filters.preset', 'this_month')
            ->has('stats')
            ->has('salesTrend')
            ->has('stationSales')
            ->has('topProducts')
        );

    $this->get('/admin?preset=today')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->where('filters.preset', 'today')
        );

    $this->get('/admin?preset=custom&startDate=2026-12-01&endDate=2026-12-15')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->where('filters.preset', 'custom')
            ->where('filters.startDate', '2026-12-01')
            ->where('filters.endDate', '2026-12-15')
        );
});

test('analytics dashboard computes gross revenue, orders, and inventory valuation accurately', function () {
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

    $this->get('/admin')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->where('stats.gross_sales', 126)
            ->where('stats.net_sales', 116)
            ->where('stats.taxes', 16)
            ->where('stats.tips', 10)
            ->where('stats.total_orders', 1)
            ->where('stats.total_diners', 4)
            ->where('stats.inventory_valuation', fn ($val) => is_numeric($val) && $val > 0)
        );
});

test('analytics dashboard returns chart series and top products table data cleanly', function () {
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

    $this->get('/admin')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->has('salesTrend.labels')
            ->has('salesTrend.data')
            ->has('stationSales.data', 2)
            ->where('topProducts.data.0.name', $product->name)
            ->where('topProducts.data.0.sold_units', 3)
        );
});
