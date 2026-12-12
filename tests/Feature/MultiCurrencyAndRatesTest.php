<?php

use App\Actions\Billing\ProcessPaymentAction;
use App\Actions\Orders\AddOrderItemAction;
use App\Actions\Orders\CreateOrderAction;
use App\Actions\Shifts\OpenCashShiftAction;
use App\Models\DiningTable;
use App\Models\ExchangeRate;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Currency\ExchangeRateService;
use Database\Seeders\AreasAndTablesSeeder;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);

    $this->cashier = User::where('email', 'cajero@restaurant.com')->first();
    $this->waiter = User::where('email', 'mesero@restaurant.com')->first();
    $this->shift = app(OpenCashShiftAction::class)->execute($this->cashier, 1000.0);
});

test('ExchangeRateService converts currencies accurately based on active rates', function () {
    $service = app(ExchangeRateService::class);

    // Update rates for predictable testing: 1 USD = 40.00 VES, 1 EUR = 42.00 VES
    $service->updateRate('USD', 40.00, 'Test Source');
    $service->updateRate('EUR', 42.00, 'Test Source');

    expect($service->getRate('USD'))->toEqual(40.00);
    expect($service->getRate('EUR'))->toEqual(42.00);
    expect($service->getBaseCurrency())->toEqual('VES');

    // 400 VES -> 10 USD
    expect($service->convertFromBase(400.00, 'USD'))->toEqual(10.00);
    // 210 VES -> 5 EUR
    expect($service->convertFromBase(210.00, 'EUR'))->toEqual(5.00);

    // 15 USD -> 600 VES
    expect($service->convertToBase(15.00, 'USD'))->toEqual(600.00);
});

test('SyncExchangeRatesCommand updates rates in database and preserves valid rates when external API fails', function () {
    Http::fake([
        'https://ve.dolarapi.com/v1/dolares/oficial' => Http::response(['promedio' => 48.2545], 200),
        'https://ve.dolarapi.com/v1/euros/oficial' => Http::response(['promedio' => 52.8765], 200),
    ]);

    $exitCode = Artisan::call('currency:sync-rates');
    expect($exitCode)->toEqual(0);

    $usdRate = ExchangeRate::where('currency', 'USD')->latest('fetched_at')->first();
    $eurRate = ExchangeRate::where('currency', 'EUR')->latest('fetched_at')->first();

    expect($usdRate)->not->toBeNull()
        ->and((float) $usdRate->rate)->toEqual(48.2545);
    expect($eurRate)->not->toBeNull()
        ->and((float) $eurRate->rate)->toEqual(52.8765);

    // Simulate external API outage: valid database rates MUST NOT be overwritten with hardcoded fallbacks
    Http::fake([
        '*' => Http::response(null, 503),
    ]);

    $service = app(ExchangeRateService::class);
    $service->syncRates();

    expect($service->getRate('USD'))->toEqual(48.2545)
        ->and($service->getRate('EUR'))->toEqual(52.8765);
});

test('payment with USD cash saves currency, exchange rate and handles change', function () {
    $service = app(ExchangeRateService::class);
    $service->updateRate('USD', 50.00, 'BCV Test');

    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);
    $product = Product::where('inventory_type', '!=', Product::TYPE_RAW_MATERIAL)->first();
    app(AddOrderItemAction::class)->execute($order, $product, 1);
    $order->refresh();

    // Say order total is in VES (e.g. 165.00 Bs -> 3.30 USD). Customer pays with 5.00 USD
    $totalVes = (float) $order->total;
    $paymentAction = app(ProcessPaymentAction::class);
    $invoice = $paymentAction->execute(
        order: $order,
        paymentMethod: 'cash_usd',
        amount: $totalVes,
        cashier: $this->cashier,
        payload: [
            'customer_name' => 'Carlos Perez',
            'customer_identification' => 'V-15987654',
            'received_usd' => 5.00,
        ]
    );

    expect($invoice->currency)->toEqual('USD')
        ->and((float) $invoice->exchange_rate)->toEqual(50.00)
        ->and((float) $invoice->received_amount)->toEqual(5.00)
        ->and((float) $invoice->change_amount)->toBeGreaterThan(0.0);
});

test('payment with Pago Movil requires operation_id reference', function () {
    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);
    $product = Product::where('inventory_type', '!=', Product::TYPE_RAW_MATERIAL)->first();
    app(AddOrderItemAction::class)->execute($order, $product, 1);
    $order->refresh();

    $paymentAction = app(ProcessPaymentAction::class);

    // Without reference -> throws exception
    expect(fn () => $paymentAction->execute(
        order: $order,
        paymentMethod: 'pago_movil',
        amount: (float) $order->total,
        cashier: $this->cashier,
        payload: [
            'customer_name' => 'Carlos Perez',
            'customer_identification' => 'V-15987654',
            // No operation_id
        ]
    ))->toThrow(InvalidArgumentException::class);

    // With reference -> succeeds
    $invoice = $paymentAction->execute(
        order: $order,
        paymentMethod: 'pago_movil',
        amount: (float) $order->total,
        cashier: $this->cashier,
        payload: [
            'customer_name' => 'Carlos Perez',
            'customer_identification' => 'V-15987654',
            'operation_id' => 'REF-PM-998877',
        ]
    );

    expect($invoice->operation_id)->toEqual('REF-PM-998877')
        ->and($invoice->payment_method)->toEqual('pago_movil');
});
