<?php

use App\Actions\Billing\ProcessPaymentAction;
use App\Actions\Orders\AddOrderItemAction;
use App\Actions\Orders\CreateOrderAction;
use App\Actions\Shifts\OpenCashShiftAction;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Billing\FiscalDocumentService;
use App\Services\Currency\ExchangeRateService;
use Database\Seeders\AreasAndTablesSeeder;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        AreasAndTablesSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);

    $this->admin = User::where('email', 'admin@restaurant.com')->first();
    $this->cashier = User::where('email', 'cajero@restaurant.com')->first();
    $this->waiter = User::where('email', 'mesero@restaurant.com')->first();
    $this->shift = app(OpenCashShiftAction::class)->execute($this->cashier, 1000.0);
});

test('product can be saved with units of measure gr, ml, unidad and sale currencies USD, EUR, VES', function () {
    // 1. Product in USD with unit 'unidad'
    $prodUsd = Product::create([
        'category_id' => 1,
        'name' => 'Corte Angus Especial',
        'sku' => 'PROD-ANGUS-USD',
        'price' => 12.00,
        'currency' => 'USD',
        'unit_of_measure' => 'unidad',
        'tax_rate' => 16.00,
        'station' => 'kitchen',
        'inventory_type' => Product::TYPE_SIMPLE,
        'current_stock' => 10,
        'is_active' => true,
    ]);

    expect($prodUsd->currency)->toEqual('USD')
        ->and($prodUsd->unit_of_measure)->toEqual('unidad')
        ->and($prodUsd->getPriceUsd())->toEqual(12.00);

    // 2. Product in EUR with unit 'ml'
    $prodEur = Product::create([
        'category_id' => 2,
        'name' => 'Copa de Vino Importado 150ml',
        'sku' => 'PROD-VINO-EUR',
        'price' => 5.00,
        'currency' => 'EUR',
        'unit_of_measure' => 'ml',
        'tax_rate' => 16.00,
        'station' => 'bar',
        'inventory_type' => Product::TYPE_SIMPLE,
        'current_stock' => 20,
        'is_active' => true,
    ]);

    expect($prodEur->currency)->toEqual('EUR')
        ->and($prodEur->unit_of_measure)->toEqual('ml')
        ->and($prodEur->getPriceEur())->toEqual(5.00);

    // 3. Product in VES with unit 'gr'
    $prodVes = Product::create([
        'category_id' => 1,
        'name' => 'Porción Papas Rústicas 250gr',
        'sku' => 'PROD-PAPAS-GR',
        'price' => 90.00,
        'currency' => 'VES',
        'unit_of_measure' => 'gr',
        'tax_rate' => 8.00, // Reduced IVA
        'station' => 'kitchen',
        'inventory_type' => Product::TYPE_SIMPLE,
        'current_stock' => 50,
        'is_active' => true,
    ]);

    expect($prodVes->currency)->toEqual('VES')
        ->and($prodVes->unit_of_measure)->toEqual('gr')
        ->and($prodVes->getTaxRate())->toEqual(8.00)
        ->and($prodVes->getPriceVes())->toEqual(90.00);

    // Check 3 currencies calculation for each
    $rateService = app(ExchangeRateService::class);
    $usdRate = $rateService->getRate('USD');
    $eurRate = $rateService->getRate('EUR');

    // For Angus: 12 USD in VES = 12 * usdRate
    expect($prodUsd->getPriceVes())->toEqual(round(12.00 * $usdRate, 2));
    expect($prodUsd->getPriceEur())->toEqual(round((12.00 * $usdRate) / $eurRate, 2));

    // For Papas: 90 VES in USD = 90 / usdRate
    expect($prodVes->getPriceUsd())->toEqual(round(90.00 / $usdRate, 2));
    expect($prodVes->getPriceEur())->toEqual(round(90.00 / $eurRate, 2));
});

test('per-product IVA is applied accurately to orders, prebills, and invoices', function () {
    // Product 1: 16% IVA (General)
    $prodGeneral = Product::create([
        'category_id' => 1,
        'name' => 'Plato Principal General',
        'sku' => 'PROD-GEN-16',
        'price' => 100.00,
        'currency' => 'VES',
        'tax_rate' => 16.00,
        'unit_of_measure' => 'unidad',
        'station' => 'kitchen',
        'inventory_type' => Product::TYPE_SIMPLE,
        'current_stock' => 10,
        'is_active' => true,
    ]);

    // Product 2: 8% IVA (Reducido)
    $prodReduced = Product::create([
        'category_id' => 1,
        'name' => 'Bebida Alícuota Reducida',
        'sku' => 'PROD-RED-8',
        'price' => 50.00,
        'currency' => 'VES',
        'tax_rate' => 8.00,
        'unit_of_measure' => 'ml',
        'station' => 'bar',
        'inventory_type' => Product::TYPE_SIMPLE,
        'current_stock' => 10,
        'is_active' => true,
    ]);

    // Product 3: 0% IVA (Exento)
    $prodExempt = Product::create([
        'category_id' => 1,
        'name' => 'Alimento Básico Exento',
        'sku' => 'PROD-EXEMPT-0',
        'price' => 40.00,
        'currency' => 'VES',
        'tax_rate' => 0.00,
        'unit_of_measure' => 'gr',
        'station' => 'kitchen',
        'inventory_type' => Product::TYPE_SIMPLE,
        'current_stock' => 10,
        'is_active' => true,
    ]);

    $table = DiningTable::first();
    $order = app(CreateOrderAction::class)->execute($this->waiter, Order::TYPE_DINE_IN, $table);

    $addAction = app(AddOrderItemAction::class);
    // 2x General: subtotal = 200 (IVA 16% included) -> Base = 172.41, IVA = 27.59
    $addAction->execute($order, $prodGeneral, 2);
    // 1x Reduced: subtotal = 50 (IVA 8% included) -> Base = 46.30, IVA = 3.70
    $addAction->execute($order, $prodReduced, 1);
    // 1x Exempt: subtotal = 40 (IVA 0%) -> Exempt = 40.00, IVA = 0.00
    $addAction->execute($order, $prodExempt, 1);

    $order->refresh();

    // Expected (Venezuelan LIVA tax-inclusive extraction):
    // Subtotal (with IVA): 200 + 50 + 40 = 290.00
    // Taxable Base: 172.41 + 46.30 = 218.71
    // Tax included in total: 27.59 + 3.70 + 0.00 = 31.29
    // Exempt: 40.00
    // Total (IVA not added again): 290.00
    expect($order->subtotal)->toEqual(290.00)
        ->and($order->tax)->toEqual(31.29)
        ->and($order->total)->toEqual(290.00);

    // Test screen-only consumption review preserves per-product IVA without DB storage or PDF printing
    expect(Schema::hasTable('prebills'))->toBeFalse();

    $reviewResponse = $this->actingAs($this->cashier)
        ->getJson("/pos/orders/{$order->id}/prebill-review");
    $reviewResponse->assertSuccessful();

    $prebill = $reviewResponse->json('summary');
    expect($prebill)->toBeArray()
        ->and($prebill['printable'])->toBeFalse()
        ->and($prebill['is_non_fiscal'])->toBeTrue()
        ->and((float) $prebill['subtotal'])->toEqual(290.00)
        ->and((float) $prebill['tax'])->toEqual(31.29)
        ->and((float) $prebill['taxable_base'])->toEqual(218.71)
        ->and((float) $prebill['exempt_amount'])->toEqual(40.00)
        ->and((float) $prebill['total'])->toEqual(290.00);

    $serviceSummary = app(FiscalDocumentService::class)->buildScreenPrebillSummary($order, $this->cashier);
    expect($serviceSummary['printable'])->toBeFalse()
        ->and((float) $serviceSummary['tax'])->toEqual(31.29);

    // Verify in-memory items contain individual tax rates and extracted LIVA taxes
    $snapshot = collect($prebill['items']);
    $itemGenSnapshot = $snapshot->firstWhere('name', 'Plato Principal General');
    expect($itemGenSnapshot['tax_rate'])->toEqual(16.0)
        ->and($itemGenSnapshot['tax'])->toEqual(27.59);

    $itemExemptSnapshot = $snapshot->firstWhere('name', 'Alimento Básico Exento');
    expect($itemExemptSnapshot['tax_rate'])->toEqual(0.0)
        ->and($itemExemptSnapshot['tax'])->toEqual(0.0);

    // Test Payment and Invoice generation preserves per-product IVA
    $paymentAction = app(ProcessPaymentAction::class);
    $invoice = $paymentAction->execute(
        order: $order,
        paymentMethod: 'cash',
        amount: 290.00,
        cashier: $this->cashier,
        payload: [
            'customer_name' => 'Cliente Fiscal IVA',
            'customer_identification' => 'J-12345678-9',
            'received_amount' => 400.0,
        ]
    );

    expect((float) $invoice->subtotal)->toEqual(290.00)
        ->and((float) $invoice->tax)->toEqual(31.29)
        ->and((float) $invoice->taxable_base)->toEqual(218.71)
        ->and((float) $invoice->exempt_amount)->toEqual(40.00)
        ->and((float) $invoice->total)->toEqual(290.00);

    // Verify fiscal data breakdown in invoice
    $fiscalSummary = collect($invoice->fiscal_data['items_tax_summary']);
    expect($fiscalSummary)->toHaveCount(3);

    $reducedFiscal = $fiscalSummary->firstWhere('name', 'Bebida Alícuota Reducida');
    expect($reducedFiscal['tax_rate'])->toEqual(8.0)
        ->and($reducedFiscal['tax'])->toEqual(3.70);
});

test('cashier receives 3-currency prices in POS index', function () {
    $response = $this->actingAs($this->cashier)->get('/pos');
    $response->assertSuccessful();

    $categories = $response->viewData('page')['props']['categories'];
    expect($categories)->not->toBeEmpty();

    $firstProduct = $categories[0]['products'][0];
    expect($firstProduct)->toHaveKey('price_ves')
        ->and($firstProduct)->toHaveKey('price_usd')
        ->and($firstProduct)->toHaveKey('price_eur')
        ->and($firstProduct)->toHaveKey('currency')
        ->and($firstProduct)->toHaveKey('tax_rate')
        ->and($firstProduct)->toHaveKey('unit_of_measure');
});
