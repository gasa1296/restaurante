<?php

use App\Actions\Billing\ProcessPaymentAction;
use App\Models\CashShift;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    Setting::clearCache();
});

function createSeniatTestOrder(User $user, ?Product $product = null, int $quantity = 1): Order
{
    $table = DiningTable::firstOrFail();
    $product ??= Product::where('is_active', true)->where('price', '>', 0)->firstOrFail();

    CashShift::firstOrCreate(
        ['status' => CashShift::STATUS_OPEN],
        [
            'user_id' => $user->id,
            'initial_amount' => 500.0,
            'expected_cash' => 500.0,
            'opened_at' => now(),
        ]
    );

    $price = (float) $product->price;
    $subtotal = round($price * $quantity, 2);

    $order = Order::create([
        'code' => 'ORD-SEN-'.strtoupper(substr(md5((string) microtime(true)), 0, 6)),
        'dining_table_id' => $table->id,
        'user_id' => $user->id,
        'type' => Order::TYPE_DINE_IN,
        'status' => Order::STATUS_ACTIVE,
        'diners_count' => 2,
        'subtotal' => $subtotal,
        'tax' => 0,
        'total' => $subtotal,
        'opened_at' => now(),
    ]);

    $order->items()->create([
        'product_id' => $product->id,
        'quantity' => $quantity,
        'unit_price' => $price,
        'tax_rate' => (float) ($product->tax_rate ?? 16.0),
        'tax' => 0,
        'subtotal' => $subtotal,
        'station' => $product->station,
        'kds_status' => 'pending',
    ]);

    return $order->fresh(['items.product']);
}

test('invoices receive consecutive unique invoice and control numbers per SENIAT Art. 13 and 14', function () {
    $admin = User::where('email', 'admin@restaurant.com')->firstOrFail();

    $order1 = createSeniatTestOrder($admin);
    $order2 = createSeniatTestOrder($admin);

    $this->actingAs($admin)
        ->post("/pos/orders/{$order1->id}/charge", [
            'payment_method' => Invoice::METHOD_CASH,
            'received_amount' => (float) $order1->total,
            'customer_name' => 'Cliente Uno',
            'customer_identification' => 'v-12345678',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post("/pos/orders/{$order2->id}/charge", [
            'payment_method' => Invoice::METHOD_CASH,
            'received_amount' => (float) $order2->total,
            'customer_name' => 'Cliente Dos',
            'customer_identification' => 'J-12345678-9',
        ])
        ->assertSessionHasNoErrors();

    $invoice1 = Invoice::where('order_id', $order1->id)->firstOrFail();
    $invoice2 = Invoice::where('order_id', $order2->id)->firstOrFail();

    expect($invoice1->invoice_number)->toEqual('00000001')
        ->and($invoice2->invoice_number)->toEqual('00000002')
        ->and($invoice1->control_number)->toEqual('00-00000001')
        ->and($invoice2->control_number)->toEqual('00-00000002')
        ->and($invoice1->customer_identification)->toEqual('V-12345678');
});

test('issued invoices are immutable at model level and reject updates to fiscal fields or deletion', function () {
    $admin = User::where('email', 'admin@restaurant.com')->firstOrFail();
    $order = createSeniatTestOrder($admin);

    $invoice = app(ProcessPaymentAction::class)->execute(
        order: $order,
        paymentMethod: Invoice::METHOD_CASH,
        amount: (float) $order->total,
        cashier: $admin,
        payload: [
            'received_amount' => (float) $order->total,
            'customer_name' => 'Cliente Inmutable',
            'customer_identification' => 'V-11223344',
        ]
    );

    expect(fn () => $invoice->update(['total' => 9999.99]))
        ->toThrow(LogicException::class);

    expect(fn () => $invoice->delete())
        ->toThrow(LogicException::class);
});

test('SENIAT RIF and client identification validation rejects malformed values', function () {
    $admin = User::where('email', 'admin@restaurant.com')->firstOrFail();
    $order = createSeniatTestOrder($admin);

    $this->actingAs($admin)
        ->post("/pos/orders/{$order->id}/charge", [
            'payment_method' => Invoice::METHOD_CASH,
            'received_amount' => (float) $order->total,
            'customer_name' => 'Cliente Malo',
            'customer_identification' => 'INVALID-ID',
        ])
        ->assertSessionHasErrors('customer_identification');

    $this->actingAs($admin)
        ->put('/admin/settings', [
            'issuer_business_name' => 'RESTAURANT PRO GOURMET, C.A.',
            'issuer_rif' => '123456',
            'issuer_address' => 'Av. Principal de Las Mercedes',
            'issuer_phone' => '0212-9910000',
            'fiscal_machine_serial' => 'Z1B8094512',
            'seniat_providence' => 'Providencia Administrativa SENIAT N° SNAT/2011/00071',
            'invoice_print_method' => 'pdf',
            'report_print_method' => 'pdf',
        ])
        ->assertSessionHasErrors('issuer_rif');

    // Valid passport format is accepted
    $this->actingAs($admin)
        ->post("/pos/orders/{$order->id}/charge", [
            'payment_method' => Invoice::METHOD_CASH,
            'received_amount' => (float) $order->total,
            'customer_name' => 'Turista Extranjero',
            'customer_identification' => 'p-ab123456',
        ])
        ->assertSessionHasNoErrors();

    $invoice = Invoice::where('order_id', $order->id)->firstOrFail();
    expect($invoice->customer_identification)->toEqual('P-AB123456');
});

test('invoices discriminate all four LIVA tax aliquots E 0%, R 8%, G 16% and A 31%', function () {
    $admin = User::where('email', 'admin@restaurant.com')->firstOrFail();
    $category = Category::firstOrFail();

    $pExempt = Product::create(['category_id' => $category->id, 'sku' => 'LIVA-E', 'name' => 'Producto Exento', 'price' => 100.00, 'tax_rate' => 0.0, 'station' => 'kitchen', 'inventory_type' => Product::TYPE_SIMPLE, 'current_stock' => 10, 'is_active' => true]);
    $pReduced = Product::create(['category_id' => $category->id, 'sku' => 'LIVA-R', 'name' => 'Producto Reducido', 'price' => 108.00, 'tax_rate' => 8.0, 'station' => 'kitchen', 'inventory_type' => Product::TYPE_SIMPLE, 'current_stock' => 10, 'is_active' => true]);
    $pGeneral = Product::create(['category_id' => $category->id, 'sku' => 'LIVA-G', 'name' => 'Producto General', 'price' => 116.00, 'tax_rate' => 16.0, 'station' => 'kitchen', 'inventory_type' => Product::TYPE_SIMPLE, 'current_stock' => 10, 'is_active' => true]);
    $pLuxury = Product::create(['category_id' => $category->id, 'sku' => 'LIVA-A', 'name' => 'Producto Suntuario', 'price' => 131.00, 'tax_rate' => 31.0, 'station' => 'bar', 'inventory_type' => Product::TYPE_SIMPLE, 'current_stock' => 10, 'is_active' => true]);

    $order = createSeniatTestOrder($admin, $pExempt, 1);
    foreach ([$pReduced, $pGeneral, $pLuxury] as $prod) {
        $order->items()->create([
            'product_id' => $prod->id,
            'quantity' => 1,
            'unit_price' => (float) $prod->price,
            'tax_rate' => (float) $prod->tax_rate,
            'tax' => 0,
            'subtotal' => (float) $prod->price,
            'station' => $prod->station,
            'kds_status' => 'pending',
        ]);
    }

    $invoice = app(ProcessPaymentAction::class)->execute(
        order: $order->fresh(['items.product']),
        paymentMethod: Invoice::METHOD_CASH,
        amount: 455.00,
        cashier: $admin,
        payload: [
            'received_amount' => 455.00,
            'customer_name' => 'Contribuyente LIVA',
            'customer_identification' => 'J-40112233-4',
        ]
    );

    $tb = $invoice->fiscal_data['tax_breakdown'];
    expect((float) $tb['exempt_amount'])->toEqual(100.00)
        ->and((float) $tb['taxable_base_reduced'])->toEqual(100.00)
        ->and((float) $tb['tax_amount_reduced'])->toEqual(8.00)
        ->and((float) $tb['taxable_base_general'])->toEqual(100.00)
        ->and((float) $tb['tax_amount_general'])->toEqual(16.00)
        ->and((float) $tb['taxable_base_additional'])->toEqual(100.00)
        ->and((float) $tb['tax_amount_additional'])->toEqual(31.00)
        ->and((float) $tb['total_iva'])->toEqual(55.00)
        ->and(Invoice::resolveTaxCode(31.0))->toEqual('A');

    $pdf = $this->actingAs($admin)->get("/pos/invoices/{$invoice->id}/print")->assertSuccessful()->getContent();
    expect($pdf)->toContain('BASE IMPONIBLE ADIC \\(A\\) 31%')
        ->and($pdf)->toContain('IVA INCLUIDO ADIC \\(A\\) 31%');
});

test('IGTF 3% applies only when issuer is special taxpayer and payment is in foreign currency', function () {
    $admin = User::where('email', 'admin@restaurant.com')->firstOrFail();

    // 1. Special taxpayer + USD cash => IGTF applied & printed
    Setting::setValue(Setting::KEY_ISSUER_IS_SPECIAL_TAXPAYER, '1', group: 'fiscal');
    $usdOrder = createSeniatTestOrder($admin);
    $usdInvoice = app(ProcessPaymentAction::class)->execute(
        order: $usdOrder,
        paymentMethod: Invoice::METHOD_CASH_USD,
        amount: (float) $usdOrder->total,
        cashier: $admin,
        payload: [
            'received_usd' => 100.00,
            'customer_name' => 'Cliente Divisas',
            'customer_identification' => 'V-19887766',
        ]
    );
    expect((float) $usdInvoice->igtf_amount)->toBeGreaterThan(0.0);
    $usdPdf = $this->actingAs($admin)->get("/pos/invoices/{$usdInvoice->id}/print")->assertSuccessful()->getContent();
    expect($usdPdf)->toContain('IGTF \\(3% Agente Percepcion\\)');

    // 2. Ordinary taxpayer (not special) + USD cash => IGTF = 0 & omitted in PDF
    Setting::setValue(Setting::KEY_ISSUER_IS_SPECIAL_TAXPAYER, '0', group: 'fiscal');
    $ordinaryOrder = createSeniatTestOrder($admin);
    $ordinaryInvoice = app(ProcessPaymentAction::class)->execute(
        order: $ordinaryOrder,
        paymentMethod: Invoice::METHOD_CASH_USD,
        amount: (float) $ordinaryOrder->total,
        cashier: $admin,
        payload: [
            'received_usd' => 100.00,
            'customer_name' => 'Cliente Ordinario',
            'customer_identification' => 'V-19887765',
        ]
    );
    expect((float) $ordinaryInvoice->igtf_amount)->toEqual(0.0);
    $ordinaryPdf = $this->actingAs($admin)->get("/pos/invoices/{$ordinaryInvoice->id}/print")->assertSuccessful()->getContent();
    expect($ordinaryPdf)->not->toContain('IGTF \\(3% Agente Percepcion\\)');

    // 3. Special taxpayer + VES cash => IGTF = 0 & omitted in PDF
    Setting::setValue(Setting::KEY_ISSUER_IS_SPECIAL_TAXPAYER, '1', group: 'fiscal');
    $vesOrder = createSeniatTestOrder($admin);
    $vesInvoice = app(ProcessPaymentAction::class)->execute(
        order: $vesOrder,
        paymentMethod: Invoice::METHOD_CASH,
        amount: (float) $vesOrder->total,
        cashier: $admin,
        payload: [
            'received_amount' => (float) $vesOrder->total,
            'customer_name' => 'Cliente Bolivares',
            'customer_identification' => 'V-19887764',
        ]
    );
    expect((float) $vesInvoice->igtf_amount)->toEqual(0.0);
    $vesPdf = $this->actingAs($admin)->get("/pos/invoices/{$vesInvoice->id}/print")->assertSuccessful()->getContent();
    expect($vesPdf)->not->toContain('IGTF \\(3% Agente Percepcion\\)');
});

test('first print is ORIGINAL and subsequent prints are marked COPIA - SIN DERECHO A CREDITO FISCAL', function () {
    $admin = User::where('email', 'admin@restaurant.com')->firstOrFail();
    $order = createSeniatTestOrder($admin);

    $invoice = app(ProcessPaymentAction::class)->execute(
        order: $order,
        paymentMethod: Invoice::METHOD_CASH,
        amount: (float) $order->total,
        cashier: $admin,
        payload: [
            'received_amount' => (float) $order->total,
            'customer_name' => 'Cliente Copia',
            'customer_identification' => 'V-22334455',
        ]
    );

    // Requesting explicit ?copy=1 before original does not consume original slot
    $previewCopy = $this->actingAs($admin)->get("/pos/invoices/{$invoice->id}/print?copy=1")->assertSuccessful()->getContent();
    expect($previewCopy)->toContain('COPIA - SIN DERECHO A CREDITO FISCAL')
        ->and($invoice->fresh()->print_count)->toEqual(0)
        ->and($invoice->fresh()->first_printed_at)->toBeNull();

    // First normal print emits ORIGINAL
    $originalPdf = $this->actingAs($admin)->get("/pos/invoices/{$invoice->id}/print")->assertSuccessful()->getContent();
    expect($originalPdf)->toContain('ORIGINAL')
        ->and($originalPdf)->not->toContain('SIN DERECHO A CREDITO FISCAL')
        ->and($invoice->fresh()->print_count)->toEqual(1)
        ->and($invoice->fresh()->first_printed_at)->not->toBeNull();

    // Second print emits COPIA with mandatory SENIAT legend
    $copyPdf = $this->actingAs($admin)->get("/pos/invoices/{$invoice->id}/print")->assertSuccessful()->getContent();
    expect($copyPdf)->toContain('COPIA - SIN DERECHO A CREDITO FISCAL')
        ->and($copyPdf)->toContain('COPIA NRO 1')
        ->and($invoice->fresh()->print_count)->toEqual(2);
});

test('authorized printer emission mode stores and prints range, printer name, RIF, providence and 8-digit elaboration date', function () {
    $admin = User::where('email', 'admin@restaurant.com')->firstOrFail();

    $this->actingAs($admin)
        ->put('/admin/settings', [
            'issuer_business_name' => 'RESTAURANT PRO GOURMET, C.A.',
            'issuer_rif' => 'J-41234567-8',
            'issuer_address' => 'Av. Principal de Las Mercedes, Edificio Centro Gourmet, Piso 1, Caracas',
            'issuer_phone' => '0212-9910000',
            'fiscal_machine_serial' => 'Z1B8094512',
            'seniat_providence' => 'Providencia Administrativa SENIAT N° SNAT/2011/00071',
            'fiscal_emission_mode' => Setting::EMISSION_MODE_AUTHORIZED_PRINTER,
            'issuer_is_special_taxpayer' => true,
            'control_number_range' => 'Desde el Nro 00-00000001 hasta el Nro 00-00010000',
            'authorized_printer_name' => 'IMPRENTA GRAFICA FISCAL, C.A.',
            'authorized_printer_rif' => 'j-30987654-3',
            'authorized_printer_providence' => 'Providencia SNAT/INTI/2025/0042 del 10/02/2025',
            'authorized_printer_date' => '15/03/2026',
            'invoice_print_method' => 'pdf',
            'report_print_method' => 'pdf',
        ])
        ->assertRedirect();

    $order = createSeniatTestOrder($admin);
    $invoice = app(ProcessPaymentAction::class)->execute(
        order: $order,
        paymentMethod: Invoice::METHOD_CASH,
        amount: (float) $order->total,
        cashier: $admin,
        payload: [
            'received_amount' => (float) $order->total,
            'customer_name' => 'Empresa Autorizada, C.A.',
            'customer_identification' => 'J-40998877-6',
        ]
    );

    $this->actingAs($admin)
        ->get("/admin/invoices/{$invoice->id}")
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Invoices/Show')
            ->where('document.document_type', 'FACTURA')
            ->where('document.issuer.emission_mode', Setting::EMISSION_MODE_AUTHORIZED_PRINTER)
            ->where('document.issuer.authorized_printer.rif', 'J-30987654-3')
            ->where('document.issuer.authorized_printer.elaboration_date', '15/03/2026')
        );

    $pdf = $this->actingAs($admin)->get("/pos/invoices/{$invoice->id}/print")->assertSuccessful()->getContent();
    expect($pdf)->toContain('IMPRENTA GRAFICA FISCAL, C.A.')
        ->and($pdf)->toContain('J-30987654-3')
        ->and($pdf)->toContain('15/03/2026')
        ->and($pdf)->toContain('00-00010000')
        ->and($pdf)->toContain('SNAT/INTI/2025/0042');
});
