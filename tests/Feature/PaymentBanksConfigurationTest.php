<?php

use App\Models\CashShift;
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

function createOpenOrderForBankTests(User $user, int $quantity = 1): Order
{
    $table = DiningTable::firstOrFail();
    $product = Product::where('is_active', true)->where('price', '>', 0)->firstOrFail();

    CashShift::firstOrCreate(
        ['status' => CashShift::STATUS_OPEN],
        [
            'user_id' => $user->id,
            'initial_amount' => 100.0,
            'expected_cash' => 100.0,
            'opened_at' => now(),
        ]
    );

    $price = (float) $product->price;
    $subtotal = round($price * $quantity, 2);

    $order = Order::create([
        'code' => 'ORD-BANK-'.strtoupper(substr(md5((string) microtime(true)), 0, 6)),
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

test('admin can configure separate pago movil, card and transfer bank lists with normalization and exposes them to pos', function () {
    $admin = User::where('email', 'admin@restaurant.com')->firstOrFail();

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
            'pago_movil_banks' => ['  Banesco  ', 'banesco', '', 'Mercantil', 'Banco de Venezuela'],
            'card_banks' => ['Bancamiga', '  bancamiga ', 'BBVA Provincial', '   '],
            'transfer_banks' => ['  Bancaribe ', 'bancaribe', 'Banco Exterior', ''],
        ])
        ->assertRedirect();

    expect(Setting::getPagoMovilBanks())->toEqual(['Banesco', 'Mercantil', 'Banco de Venezuela'])
        ->and(Setting::getCardBanks())->toEqual(['Bancamiga', 'BBVA Provincial'])
        ->and(Setting::getTransferBanks())->toEqual(['Bancaribe', 'Banco Exterior']);

    $this->actingAs($admin)
        ->get('/admin/settings')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Settings/Edit')
            ->where('settings.pago_movil_banks', ['Banesco', 'Mercantil', 'Banco de Venezuela'])
            ->where('settings.card_banks', ['Bancamiga', 'BBVA Provincial'])
            ->where('settings.transfer_banks', ['Bancaribe', 'Banco Exterior'])
        );

    $this->actingAs($admin)
        ->get('/pos')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Pos/Index')
            ->where('payment_banks.pago_movil', ['Banesco', 'Mercantil', 'Banco de Venezuela'])
            ->where('payment_banks.card', ['Bancamiga', 'BBVA Provincial'])
            ->where('payment_banks.transfer', ['Bancaribe', 'Banco Exterior'])
        );
});

test('single pago movil, card and transfer charges enforce their own configured bank list and persist bank on invoice', function () {
    $admin = User::where('email', 'admin@restaurant.com')->firstOrFail();

    Setting::setPagoMovilBanks(['Banesco', 'Mercantil']);
    Setting::setCardBanks(['Bancamiga', 'BNC']);
    Setting::setTransferBanks(['Bancaribe', 'Banco Exterior']);

    $order = createOpenOrderForBankTests($admin);

    // Missing bank for pago_movil is rejected
    $this->actingAs($admin)
        ->post("/pos/orders/{$order->id}/charge", [
            'payment_method' => Invoice::METHOD_PAGO_MOVIL,
            'reference' => 'PM-1001',
            'customer_name' => 'Cliente Test',
            'customer_identification' => 'V-12345678',
        ])
        ->assertSessionHasErrors('payment');

    // Card-only bank is rejected for pago_movil
    $this->actingAs($admin)
        ->post("/pos/orders/{$order->id}/charge", [
            'payment_method' => Invoice::METHOD_PAGO_MOVIL,
            'reference' => 'PM-1001',
            'bank' => 'Bancamiga',
            'customer_name' => 'Cliente Test',
            'customer_identification' => 'V-12345678',
        ])
        ->assertSessionHasErrors('payment');

    // Valid pago_movil bank succeeds and persists
    $this->actingAs($admin)
        ->post("/pos/orders/{$order->id}/charge", [
            'payment_method' => Invoice::METHOD_PAGO_MOVIL,
            'reference' => 'PM-1001',
            'bank' => 'Mercantil',
            'customer_name' => 'Cliente Test',
            'customer_identification' => 'V-12345678',
        ])
        ->assertSessionHasNoErrors();

    $invoice = Invoice::where('order_id', $order->id)->firstOrFail();
    expect($invoice->payment_breakdown['bank'] ?? null)->toEqual('Mercantil');

    $this->actingAs($admin)
        ->get("/admin/invoices/{$invoice->id}")
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Invoices/Show')
            ->where('document.payment.bank', 'Mercantil')
        );

    $pdfResponse = $this->actingAs($admin)->get("/pos/invoices/{$invoice->id}/print");
    $pdfResponse->assertSuccessful();
    expect($pdfResponse->headers->get('content-type'))->toContain('application/pdf');

    // Second order for card validation
    $cardOrder = createOpenOrderForBankTests($admin);

    $this->actingAs($admin)
        ->post("/pos/orders/{$cardOrder->id}/charge", [
            'payment_method' => Invoice::METHOD_CARD,
            'reference' => 'AUTH-2002',
            'bank' => 'Mercantil',
            'customer_name' => 'Cliente Tarjeta',
            'customer_identification' => 'V-87654321',
        ])
        ->assertSessionHasErrors('payment');

    $this->actingAs($admin)
        ->post("/pos/orders/{$cardOrder->id}/charge", [
            'payment_method' => Invoice::METHOD_CARD,
            'reference' => 'AUTH-2002',
            'bank' => 'Bancamiga',
            'customer_name' => 'Cliente Tarjeta',
            'customer_identification' => 'V-87654321',
        ])
        ->assertSessionHasNoErrors();

    $cardInvoice = Invoice::where('order_id', $cardOrder->id)->firstOrFail();
    expect($cardInvoice->payment_breakdown['bank'] ?? null)->toEqual('Bancamiga');

    // Third order for transfer validation
    $transferOrder = createOpenOrderForBankTests($admin);

    $this->actingAs($admin)
        ->post("/pos/orders/{$transferOrder->id}/charge", [
            'payment_method' => Invoice::METHOD_TRANSFER,
            'reference' => 'TRF-3003',
            'customer_name' => 'Cliente Transferencia',
            'customer_identification' => 'V-55443322',
        ])
        ->assertSessionHasErrors('payment');

    $this->actingAs($admin)
        ->post("/pos/orders/{$transferOrder->id}/charge", [
            'payment_method' => Invoice::METHOD_TRANSFER,
            'reference' => 'TRF-3003',
            'bank' => 'Mercantil',
            'customer_name' => 'Cliente Transferencia',
            'customer_identification' => 'V-55443322',
        ])
        ->assertSessionHasErrors('payment');

    $this->actingAs($admin)
        ->post("/pos/orders/{$transferOrder->id}/charge", [
            'payment_method' => Invoice::METHOD_TRANSFER,
            'reference' => 'TRF-3003',
            'bank' => 'Bancaribe',
            'customer_name' => 'Cliente Transferencia',
            'customer_identification' => 'V-55443322',
        ])
        ->assertSessionHasNoErrors();

    $transferInvoice = Invoice::where('order_id', $transferOrder->id)->firstOrFail();
    expect($transferInvoice->payment_breakdown['bank'] ?? null)->toEqual('Bancaribe');

    $this->actingAs($admin)
        ->get("/admin/invoices/{$transferInvoice->id}")
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Invoices/Show')
            ->where('document.payment.bank', 'Bancaribe')
        );

    $transferPdf = $this->actingAs($admin)->get("/pos/invoices/{$transferInvoice->id}/print");
    $transferPdf->assertSuccessful();
    expect($transferPdf->headers->get('content-type'))->toContain('application/pdf');
});

test('split payments validate and persist method-specific banks per payment line including transfer', function () {
    $admin = User::where('email', 'admin@restaurant.com')->firstOrFail();

    Setting::setPagoMovilBanks(['Banesco']);
    Setting::setCardBanks(['Bancamiga']);
    Setting::setTransferBanks(['Bancaribe']);

    $order = createOpenOrderForBankTests($admin, 3);
    $part1 = round((float) $order->total / 3, 2);
    $part2 = round((float) $order->total / 3, 2);
    $part3 = round((float) $order->total - $part1 - $part2, 2);

    // Mismatched bank on transfer split line is rejected
    $this->actingAs($admin)
        ->post("/pos/orders/{$order->id}/charge", [
            'payment_method' => Invoice::METHOD_SPLIT,
            'customer_name' => 'Cliente Mixto',
            'customer_identification' => 'V-11223344',
            'payments' => [
                [
                    'method' => Invoice::METHOD_PAGO_MOVIL,
                    'amount' => $part1,
                    'reference' => 'PM-555',
                    'bank' => 'Banesco',
                ],
                [
                    'method' => Invoice::METHOD_CARD,
                    'amount' => $part2,
                    'reference' => 'AUTH-777',
                    'bank' => 'Bancamiga',
                ],
                [
                    'method' => Invoice::METHOD_TRANSFER,
                    'amount' => $part3,
                    'reference' => 'TRF-999',
                    'bank' => 'Banesco',
                ],
            ],
        ])
        ->assertSessionHasErrors('payment');

    // Valid split payment succeeds and persists per-line bank
    $this->actingAs($admin)
        ->post("/pos/orders/{$order->id}/charge", [
            'payment_method' => Invoice::METHOD_SPLIT,
            'customer_name' => 'Cliente Mixto',
            'customer_identification' => 'V-11223344',
            'payments' => [
                [
                    'method' => Invoice::METHOD_PAGO_MOVIL,
                    'amount' => $part1,
                    'reference' => 'PM-555',
                    'bank' => 'Banesco',
                ],
                [
                    'method' => Invoice::METHOD_CARD,
                    'amount' => $part2,
                    'reference' => 'AUTH-777',
                    'bank' => 'Bancamiga',
                ],
                [
                    'method' => Invoice::METHOD_TRANSFER,
                    'amount' => $part3,
                    'reference' => 'TRF-999',
                    'bank' => 'Bancaribe',
                ],
            ],
        ])
        ->assertSessionHasNoErrors();

    $invoice = Invoice::where('order_id', $order->id)->firstOrFail();
    $payments = $invoice->payment_breakdown['payments'] ?? [];
    expect($payments)->toHaveCount(3)
        ->and($payments[0]['bank'] ?? null)->toEqual('Banesco')
        ->and($payments[1]['bank'] ?? null)->toEqual('Bancamiga')
        ->and($payments[2]['bank'] ?? null)->toEqual('Bancaribe');

    $this->actingAs($admin)
        ->get("/admin/invoices/{$invoice->id}")
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Invoices/Show')
            ->where('document.split_payments.0.bank', 'Banesco')
            ->where('document.split_payments.1.bank', 'Bancamiga')
            ->where('document.split_payments.2.bank', 'Bancaribe')
        );
});

test('pago movil, card and transfer charges remain allowed without bank when bank lists are cleared', function () {
    $admin = User::where('email', 'admin@restaurant.com')->firstOrFail();

    Setting::setPagoMovilBanks([]);
    Setting::setCardBanks([]);
    Setting::setTransferBanks([]);

    $pmOrder = createOpenOrderForBankTests($admin);
    $this->actingAs($admin)
        ->post("/pos/orders/{$pmOrder->id}/charge", [
            'payment_method' => Invoice::METHOD_PAGO_MOVIL,
            'reference' => 'PM-NOBANK-1',
            'customer_name' => 'Cliente Libre',
            'customer_identification' => 'V-99887766',
        ])
        ->assertSessionHasNoErrors();
    $pmInvoice = Invoice::where('order_id', $pmOrder->id)->firstOrFail();
    expect($pmInvoice->payment_breakdown['bank'] ?? null)->toBeNull();

    $transferOrder = createOpenOrderForBankTests($admin);
    $this->actingAs($admin)
        ->post("/pos/orders/{$transferOrder->id}/charge", [
            'payment_method' => Invoice::METHOD_TRANSFER,
            'reference' => 'TRF-NOBANK-1',
            'customer_name' => 'Cliente Libre Transfer',
            'customer_identification' => 'V-99887767',
        ])
        ->assertSessionHasNoErrors();
    $transferInvoice = Invoice::where('order_id', $transferOrder->id)->firstOrFail();
    expect($transferInvoice->payment_breakdown['bank'] ?? null)->toBeNull();
});
