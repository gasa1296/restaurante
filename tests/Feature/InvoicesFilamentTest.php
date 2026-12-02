<?php

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Prebills\Pages\ListPrebills;
use App\Filament\Resources\Prebills\Pages\ViewPrebill;
use App\Filament\Resources\Prebills\PrebillResource;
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
use Livewire\Livewire;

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
        ->assertSuccessful();

    Livewire::actingAs($this->admin)
        ->test(ListInvoices::class)
        ->assertCanSeeTableRecords([$this->invoice])
        ->assertTableColumnExists('invoice_number')
        ->assertTableColumnExists('control_number')
        ->assertTableColumnExists('order.code')
        ->assertTableColumnExists('customer_name')
        ->assertTableColumnExists('payment_method')
        ->assertTableColumnExists('exempt_amount')
        ->assertTableColumnExists('taxable_base')
        ->assertTableColumnExists('igtf_amount')
        ->assertTableColumnExists('total')
        ->assertActionDoesNotExist('create');
});

test('invoices table has view and print pdf actions and does not allow editing or deletion', function () {
    Livewire::actingAs($this->admin)
        ->test(ListInvoices::class)
        ->assertTableActionExists('view')
        ->assertTableActionExists('print_pdf')
        ->assertTableActionDoesNotExist('edit')
        ->assertTableActionDoesNotExist('delete');

    expect(InvoiceResource::canCreate())->toBeFalse()
        ->and(InvoiceResource::canEdit($this->invoice))->toBeFalse()
        ->and(InvoiceResource::canDelete($this->invoice))->toBeFalse()
        ->and(InvoiceResource::canDeleteAny())->toBeFalse();

    // Direct access to edit and create routes must be not found / rejected
    $this->actingAs($this->admin)
        ->get('/admin/invoices/create')
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->get("/admin/invoices/{$this->invoice->id}/edit")
        ->assertNotFound();
});

test('admin can view invoice detail with full venezuelan fiscal fields and it is not blank', function () {
    expect($this->invoice->control_number)->toStartWith('00-')
        ->and($this->invoice->issuer_rif)->not->toBeEmpty()
        ->and($this->invoice->issuer_business_name)->not->toBeEmpty()
        ->and($this->invoice->fiscal_machine_serial)->not->toBeEmpty()
        ->and((float) $this->invoice->taxable_base)->toEqual(252.00) // 300.00 - 48.00 IVA included
        ->and((float) $this->invoice->exempt_amount)->toEqual(0.00)
        ->and((float) $this->invoice->igtf_amount)->toEqual(6.75); // 3% of 225.00 Bs paid in cash_usd

    $this->actingAs($this->admin)
        ->get("/admin/invoices/{$this->invoice->id}")
        ->assertSuccessful();

    Livewire::actingAs($this->admin)
        ->test(ViewInvoice::class, [
            'record' => $this->invoice->getRouteKey(),
        ])
        ->assertFormSet([
            'invoice_number' => 'FAC-TEST-0001',
            'control_number' => $this->invoice->control_number,
            'customer_name' => 'Empresa Test, C.A.',
            'customer_identification' => 'J-12345678-9',
            'customer_address' => 'Av. Francisco de Miranda, Chacao, Caracas',
            'customer_phone' => '0212-9998877',
            'exempt_amount' => 0.00,
            'taxable_base' => 252.00,
            'subtotal' => 300.00,
            'tax' => 48.00,
            'tip' => 20.00,
            'igtf_amount' => 6.75,
            'total' => 320.00,
            'currency' => 'VES',
            'operation_id' => 'OP-SPLIT-999',
        ])
        ->assertSeeHtml('Pabellón Criollo Especial')
        ->assertSeeHtml('Bs. 300,00')
        ->assertSeeHtml('Bs. 48,00')
        ->assertSeeHtml('Pago Móvil')
        ->assertSeeHtml('REF-PM-123456')
        ->assertSeeHtml('(G) 16%')
        ->assertActionExists('print_pdf');
});

test('prebill mirrors venezuelan invoice structure and is immutable in filament', function () {
    expect($this->prebill->issuer_rif)->toEqual($this->invoice->issuer_rif)
        ->and($this->prebill->issuer_business_name)->toEqual($this->invoice->issuer_business_name)
        ->and($this->prebill->customer_name)->toEqual('Empresa Test, C.A.')
        ->and($this->prebill->customer_identification)->toEqual('J-12345678-9')
        ->and($this->prebill->customer_address)->toEqual('Av. Francisco de Miranda, Chacao, Caracas')
        ->and((float) $this->prebill->taxable_base)->toEqual(252.00)
        ->and((float) $this->prebill->exempt_amount)->toEqual(0.00)
        ->and((float) $this->prebill->igtf_amount)->toEqual(9.60) // 3% referential IGTF over 320.00 Bs
        ->and($this->prebill->fiscal_data['is_non_fiscal'])->toBeTrue();

    expect(PrebillResource::canCreate())->toBeFalse()
        ->and(PrebillResource::canEdit($this->prebill))->toBeFalse()
        ->and(PrebillResource::canDelete($this->prebill))->toBeFalse()
        ->and(PrebillResource::canDeleteAny())->toBeFalse();

    Livewire::actingAs($this->admin)
        ->test(ListPrebills::class)
        ->assertCanSeeTableRecords([$this->prebill])
        ->assertTableColumnExists('code')
        ->assertTableColumnExists('customer_name')
        ->assertTableColumnExists('exempt_amount')
        ->assertTableColumnExists('taxable_base')
        ->assertTableColumnExists('igtf_amount')
        ->assertTableActionExists('view')
        ->assertTableActionExists('print_pdf')
        ->assertTableActionDoesNotExist('edit')
        ->assertTableActionDoesNotExist('delete');

    Livewire::actingAs($this->admin)
        ->test(ViewPrebill::class, [
            'record' => $this->prebill->getRouteKey(),
        ])
        ->assertFormSet([
            'code' => 'PRE-TEST-0001',
            'customer_name' => 'Empresa Test, C.A.',
            'customer_identification' => 'J-12345678-9',
            'customer_address' => 'Av. Francisco de Miranda, Chacao, Caracas',
            'exempt_amount' => 0.00,
            'taxable_base' => 252.00,
            'subtotal' => 300.00,
            'tax' => 48.00,
            'tip' => 20.00,
            'igtf_amount' => 9.60,
            'total' => 320.00,
        ])
        ->assertSeeHtml('Pabellón Criollo Especial')
        ->assertSeeHtml('(G) 16%')
        ->assertActionExists('print_pdf');
});
