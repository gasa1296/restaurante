<?php

use App\Actions\Orders\CreateOrderAction;
use App\Actions\Shifts\CloseCashShiftAction;
use App\Actions\Shifts\GetShiftSummaryAction;
use App\Actions\Shifts\OpenCashShiftAction;
use App\Actions\Shifts\RecordCashMovementAction;
use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\AreasAndTablesSeeder;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);

    $this->cashier = User::where('email', 'cajero@restaurant.com')->first();
    $this->waiter = User::where('email', 'mesero@restaurant.com')->first();
});

test('cashier can open a cash shift', function () {
    $action = app(OpenCashShiftAction::class);
    $shift = $action->execute($this->cashier, 1500.00);

    expect($shift->status)->toEqual(CashShift::STATUS_OPEN)
        ->and($shift->user_id)->toEqual($this->cashier->id)
        ->and((float) $shift->initial_amount)->toEqual(1500.00)
        ->and((float) $shift->expected_cash)->toEqual(1500.00);
});

test('cashier can record manual cash-in and cash-out movements', function () {
    $shift = app(OpenCashShiftAction::class)->execute($this->cashier, 500.00);
    $recordAction = app(RecordCashMovementAction::class);

    // Manual Cash In (Ingreso)
    $inMovement = $recordAction->execute(
        shift: $shift,
        user: $this->cashier,
        type: CashMovement::TYPE_IN,
        amount: 200.00,
        reason: 'Dotación adicional de cambio'
    );

    expect($inMovement->type)->toEqual(CashMovement::TYPE_IN)
        ->and((float) $inMovement->amount)->toEqual(200.00)
        ->and($inMovement->reason)->toEqual('Dotación adicional de cambio');

    // Manual Cash Out (Egreso)
    $outMovement = $recordAction->execute(
        shift: $shift,
        user: $this->cashier,
        type: CashMovement::TYPE_OUT,
        amount: 50.00,
        reason: 'Compra de hielo de emergencia'
    );

    expect($outMovement->type)->toEqual(CashMovement::TYPE_OUT)
        ->and((float) $outMovement->amount)->toEqual(50.00);

    expect($shift->movements)->toHaveCount(2);
    expect($shift->getManualInTotal())->toEqual(200.00);
    expect($shift->getManualOutTotal())->toEqual(50.00);
});

test('calculateExpectedCash dynamically factors initial cash, cash sales, and manual movements', function () {
    $shift = app(OpenCashShiftAction::class)->execute($this->cashier, 1000.00);
    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);

    // Register a cash sale invoice directly attached to this shift
    Invoice::create([
        'invoice_number' => 'FAC-TEST-001',
        'order_id' => $order->id,
        'cash_shift_id' => $shift->id,
        'subtotal' => 200.00,
        'tax' => 32.00,
        'total' => 232.00,
        'payment_method' => 'cash',
        'received_amount' => 250.00,
        'change_amount' => 18.00,
        'customer_name' => 'Juan Perez',
        'customer_identification' => 'V-99887766',
    ]);

    // Manual cash in: 100
    app(RecordCashMovementAction::class)->execute($shift, $this->cashier, CashMovement::TYPE_IN, 100.00, 'Ingreso');
    // Manual cash out: 50
    app(RecordCashMovementAction::class)->execute($shift, $this->cashier, CashMovement::TYPE_OUT, 50.00, 'Gasto menor');

    // Expected = 1000 + 232 (sales) + 100 (in) - 50 (out) = 1282.00
    expect($shift->calculateExpectedCash())->toEqual(1282.00);
});

test('closing shift calculates physical cash count, difference and generates Corte Z summary', function () {
    $shift = app(OpenCashShiftAction::class)->execute($this->cashier, 1000.00);
    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);

    // Sale of 200 in cash
    Invoice::create([
        'invoice_number' => 'FAC-TEST-002',
        'order_id' => $order->id,
        'cash_shift_id' => $shift->id,
        'subtotal' => 200.00,
        'tax' => 32.00,
        'total' => 232.00,
        'payment_method' => 'cash',
        'received_amount' => 232.00,
        'customer_name' => 'Maria Gonzalez',
        'customer_identification' => 'V-11223344',
    ]);

    // Expected = 1232.00. Physical counted = 1230.00 -> Difference = -2.00 (Faltante)
    $closed = app(CloseCashShiftAction::class)->execute($shift, 1230.00, 'Faltante de 2 Bs');

    expect($closed->status)->toEqual(CashShift::STATUS_CLOSED)
        ->and((float) $closed->expected_cash)->toEqual(1232.00)
        ->and((float) $closed->actual_cash)->toEqual(1230.00)
        ->and((float) $closed->difference)->toEqual(-2.00)
        ->and($closed->closed_at)->not->toBeNull();

    // Corte Z summary check
    $summary = app(GetShiftSummaryAction::class)->execute($closed);
    expect($summary['initial_amount'])->toEqual(1000.00)
        ->and($summary['cash_sales'])->toEqual(232.00)
        ->and($summary['expected_cash'])->toEqual(1232.00)
        ->and($summary['actual_cash'])->toEqual(1230.00)
        ->and($summary['difference'])->toEqual(-2.00);
});

test('cashier can execute cash movement, summary and close through HTTP endpoints', function () {
    $this->actingAs($this->cashier);
    $shift = app(OpenCashShiftAction::class)->execute($this->cashier, 1000.00);

    // 1. Post cash movement
    $response = $this->post('/cashier/shift/movement', [
        'type' => 'in',
        'amount' => 150.00,
        'reason' => 'Cambio de billetes',
    ]);
    $response->assertRedirect();
    expect($shift->fresh()->movements)->toHaveCount(1);

    // 2. Get current shift summary
    $summaryResponse = $this->getJson('/cashier/shift/current');
    $summaryResponse->assertSuccessful();
    expect($summaryResponse->json('has_open_shift'))->toBeTrue()
        ->and($summaryResponse->json('shift.expected_cash'))->toEqual(1150.00);

    // 3. Close shift
    $closeResponse = $this->post('/cashier/shift/close', [
        'actual_cash' => 1150.00,
        'notes' => 'Cierre perfecto',
    ]);
    $closeResponse->assertRedirect();
    expect($shift->fresh()->status)->toEqual(CashShift::STATUS_CLOSED);
});

test('shift summary and expected cash correctly account for split payment invoices', function () {
    $shift = app(OpenCashShiftAction::class)->execute($this->cashier, 1000.00);
    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);

    // Create an invoice with split payment: Bs. 150 Cash, Bs. 200 Card, total Bs. 350
    Invoice::create([
        'invoice_number' => 'FAC-SPLIT-001',
        'order_id' => $order->id,
        'cash_shift_id' => $shift->id,
        'subtotal' => 300.00,
        'tax' => 50.00,
        'total' => 350.00,
        'payment_method' => 'split',
        'received_amount' => 350.00,
        'change_amount' => 0.00,
        'customer_name' => 'Cliente Split',
        'customer_identification' => 'V-99887766',
        'payment_breakdown' => [
            'payments' => [
                ['method' => 'cash', 'amount' => 150.00, 'received_amount' => 150.00],
                ['method' => 'card', 'amount' => 200.00, 'reference' => 'CARD-123'],
            ],
        ],
    ]);

    expect($shift->calculateExpectedCash())->toEqual(1150.00);

    $summary = app(GetShiftSummaryAction::class)->execute($shift);
    expect($summary['cash_sales'])->toEqual(150.00);
    expect($summary['financials']['by_method'])->toHaveKey('cash');
    expect($summary['financials']['by_method']['cash']['total'])->toEqual(150.00);
    expect($summary['financials']['by_method'])->toHaveKey('card');
    expect($summary['financials']['by_method']['card']['total'])->toEqual(200.00);
    // Split invoices must NOT be double-counted inside by_method
    expect($summary['financials']['by_method'])->not->toHaveKey('split');
    $sumByMethod = collect($summary['financials']['by_method'])->sum('total');
    expect(round($sumByMethod, 2))->toEqual(350.00);
    expect($summary['financials']['split_summary'])->toEqual([
        'count' => 1,
        'total' => 350.00,
    ]);
});
