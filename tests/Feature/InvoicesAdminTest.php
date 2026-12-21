<?php

use App\Models\Category;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Prebill;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\AreasAndTablesSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        SettingsSeeder::class,
    ]);

    $this->admin = User::where('email', 'admin@restaurant.com')->first();
    $this->customer = Customer::create([
        'name' => 'Empresa Test, C.A.',
        'identification_number' => 'J-12345678-9',
        'address' => 'Av. Francisco de Miranda, Chacao, Caracas',
        'phone' => '0212-9998877',
    ]);

    $category = Category::create([
        'name' => 'Comida',
        'station' => 'kitchen',
        'is_active' => true,
    ]);

    $this->product = Product::create([
        'category_id' => $category->id,
        'sku' => 'TEST-MEAL-1',
        'name' => 'Pabellón Criollo Especial',
        'price' => 150.00,
        'cost' => 60.00,
        'current_stock' => 50,
        'station' => 'kitchen',
        'inventory_type' => Product::TYPE_SIMPLE,
        'is_active' => true,
    ]);

    $table = DiningTable::first();
    $this->order = Order::create([
        'dining_table_id' => $table->id,
        'user_id' => $this->admin->id,
        'customer_id' => $this->customer->id,
        'code' => 'ORD-INV-TEST',
        'status' => 'paid',
        'type' => 'dine_in',
        'subtotal' => 300.00,
        'tax' => 48.00,
        'tip' => 20.00,
        'total' => 320.00,
    ]);

    OrderItem::create([
        'order_id' => $this->order->id,
        'product_id' => $this->product->id,
        'quantity' => 2,
        'unit_price' => 150.00,
        'subtotal' => 300.00,
        'tax_rate' => 16.00,
        'tax' => 48.00,
    ]);

    $this->prebill = Prebill::create([
        'order_id' => $this->order->id,
        'user_id' => $this->admin->id,
        'customer_id' => $this->customer->id,
        'customer_name' => 'Empresa Test, C.A.',
        'customer_identification' => 'J-12345678-9',
        'customer_address' => 'Av. Francisco de Miranda, Chacao, Caracas',
        'customer_phone' => '0212-9998877',
        'code' => 'PRE-TEST-0001',
        'subtotal' => 300.00,
        'tax' => 48.00,
        'tip' => 20.00,
        'total' => 320.00,
        'items_count' => 2,
    ]);

    $this->invoice = Invoice::create([
        'order_id' => $this->order->id,
        'customer_id' => $this->customer->id,
        'customer_name' => 'Empresa Test, C.A.',
        'customer_identification' => 'J-12345678-9',
        'customer_address' => 'Av. Francisco de Miranda, Chacao, Caracas',
        'customer_phone' => '0212-9998877',
        'invoice_number' => 'FAC-TEST-0001',
        'payment_method' => Invoice::METHOD_SPLIT,
        'currency' => 'VES',
        'exchange_rate' => 45.00,
        'operation_id' => 'OP-SPLIT-999',
        'subtotal' => 300.00,
        'tax' => 48.00,
        'tip' => 20.00,
        'total' => 320.00,
        'received_amount' => 320.00,
        'change_amount' => 0.00,
        'payment_breakdown' => [
            'transaction_id' => 'SPLIT-TX-001',
            'payments' => [
                [
                    'method' => 'cash_usd',
                    'amount' => 225.00,
                    'reference' => 'USD-CASH-5',
                    'change' => 0,
                ],
                [
                    'method' => 'pago_movil',
                    'amount' => 95.00,
                    'reference' => 'REF-PM-123456',
                    'change' => 0,
                ],
            ],
        ],
    ]);
});

test('admin can access invoices list page and see invoice data displayed', function () {
    $this->actingAs($this->admin)
        ->get('/admin/invoices')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Invoices/Index')
            ->has('invoices.data', 1)
            ->where('invoices.data.0.invoice_number', 'FAC-TEST-0001')
            ->where('invoices.data.0.control_number', $this->invoice->control_number)
            ->where('invoices.data.0.customer_name', 'Empresa Test, C.A.')
            ->where('invoices.data.0.total', 320)
            ->where('invoices.data.0.igtf_amount', 6.75)
        );
});

test('invoices are immutable in admin panel and disallow creation, editing, or deletion', function () {
    expect($this->admin->can('create', Invoice::class))->toBeFalse()
        ->and($this->admin->can('update', $this->invoice))->toBeFalse()
        ->and($this->admin->can('delete', $this->invoice))->toBeFalse()
        ->and($this->admin->can('deleteAny', Invoice::class))->toBeFalse();

    $this->actingAs($this->admin)
        ->get('/admin/invoices/create')
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->get("/admin/invoices/{$this->invoice->id}/edit")
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->delete("/admin/invoices/{$this->invoice->id}")
        ->assertStatus(405);
});

test('admin can view invoice detail with full venezuelan fiscal fields', function () {
    expect($this->invoice->control_number)->toStartWith('00-')
        ->and($this->invoice->issuer_rif)->not->toBeEmpty()
        ->and($this->invoice->issuer_business_name)->not->toBeEmpty()
        ->and($this->invoice->fiscal_machine_serial)->not->toBeEmpty()
        ->and((float) $this->invoice->taxable_base)->toEqual(252.00)
        ->and((float) $this->invoice->exempt_amount)->toEqual(0.00)
        ->and((float) $this->invoice->igtf_amount)->toEqual(6.75);

    $this->actingAs($this->admin)
        ->get("/admin/invoices/{$this->invoice->id}")
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Invoices/Show')
            ->where('document.kind', 'invoice')
            ->where('document.document_number', 'FAC-TEST-0001')
            ->where('document.control_number', $this->invoice->control_number)
            ->where('document.customer.name', 'Empresa Test, C.A.')
            ->where('document.customer.identification', 'J-12345678-9')
            ->where('document.customer.address', 'Av. Francisco de Miranda, Chacao, Caracas')
            ->where('document.customer.phone', '0212-9998877')
            ->where('document.amounts.exempt_amount', 0)
            ->where('document.amounts.taxable_base', 252)
            ->where('document.amounts.subtotal', 300)
            ->where('document.amounts.tax', 48)
            ->where('document.amounts.tip', 20)
            ->where('document.amounts.igtf_amount', 6.75)
            ->where('document.amounts.total', 320)
            ->where('document.payment.currency', 'VES')
            ->where('document.payment.operation_id', 'OP-SPLIT-999')
            ->where('document.show_split_payments', true)
            ->where('document.split_payments.1.reference', 'REF-PM-123456')
            ->where('document.items.0.name', 'Pabellón Criollo Especial')
            ->where('document.items.0.tax_code', 'G')
            ->where('document.items.0.tax_rate', 16)
        );
});

test('prebill mirrors venezuelan invoice structure and is immutable in admin panel', function () {
    expect($this->prebill->issuer_rif)->toEqual($this->invoice->issuer_rif)
        ->and($this->prebill->issuer_business_name)->toEqual($this->invoice->issuer_business_name)
        ->and($this->prebill->customer_name)->toEqual('Empresa Test, C.A.')
        ->and($this->prebill->customer_identification)->toEqual('J-12345678-9')
        ->and($this->prebill->customer_address)->toEqual('Av. Francisco de Miranda, Chacao, Caracas')
        ->and((float) $this->prebill->taxable_base)->toEqual(252.00)
        ->and((float) $this->prebill->exempt_amount)->toEqual(0.00)
        ->and((float) $this->prebill->igtf_amount)->toEqual(9.60)
        ->and($this->prebill->fiscal_data['is_non_fiscal'])->toBeTrue();

    expect($this->admin->can('create', Prebill::class))->toBeFalse()
        ->and($this->admin->can('update', $this->prebill))->toBeFalse()
        ->and($this->admin->can('delete', $this->prebill))->toBeFalse()
        ->and($this->admin->can('deleteAny', Prebill::class))->toBeFalse();

    $this->actingAs($this->admin)
        ->get('/admin/prebills/create')
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->get("/admin/prebills/{$this->prebill->id}/edit")
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->get('/admin/prebills')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Prebills/Index')
            ->has('prebills.data', 1)
            ->where('prebills.data.0.code', 'PRE-TEST-0001')
            ->where('prebills.data.0.igtf_amount', 9.6)
        );

    $this->actingAs($this->admin)
        ->get("/admin/prebills/{$this->prebill->id}")
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Prebills/Show')
            ->where('document.kind', 'prebill')
            ->where('document.document_number', 'PRE-TEST-0001')
            ->where('document.customer.name', 'Empresa Test, C.A.')
            ->where('document.amounts.taxable_base', 252)
            ->where('document.amounts.igtf_amount', 9.6)
            ->where('document.amounts.total', 320)
            ->where('document.items.0.name', 'Pabellón Criollo Especial')
            ->where('document.items.0.tax_code', 'G')
        );
});
