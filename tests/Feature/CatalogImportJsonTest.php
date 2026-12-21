<?php

use App\Models\Product;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Catalog\CatalogImportService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('imports raw materials, simple products, and compound products with recipes from json', function () {
    $service = app(CatalogImportService::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $json = json_encode([
        'categorias' => [
            [
                'nombre' => 'Pizzas & Pastas',
                'estacion' => 'cocina',
                'color' => '#e11d48',
            ],
            [
                'nombre' => 'Cervezas Artesanales',
                'estacion' => 'barra',
                'color' => '#d97706',
            ],
        ],
        'materias_primas' => [
            [
                'nombre' => 'Harina de Trigo 00',
                'sku' => 'RM-FLOUR',
                'unidad_medida' => 'kg',
                'costo' => 25.0,
                'stock_actual' => 50.0,
                'stock_minimo' => 10.0,
                'estacion' => 'cocina',
            ],
            [
                'nombre' => 'Queso Mozzarella',
                'sku' => 'RM-MOZZARELLA',
                'unidad_medida' => 'kg',
                'costo' => 90.0,
                'stock_actual' => 20.0,
                'stock_minimo' => 5.0,
                'estacion' => 'cocina',
            ],
            [
                'nombre' => 'Salsa de Tomate Base',
                'sku' => 'RM-TOMATO-SAUCE',
                'unidad_medida' => 'kg',
                'costo' => 30.0,
                'stock_actual' => 15.0,
                'stock_minimo' => 3.0,
                'estacion' => 'cocina',
            ],
        ],
        'productos_simples' => [
            [
                'nombre' => 'Cerveza IPA 330ml',
                'sku' => 'PROD-IPA-330',
                'categoria' => 'Cervezas Artesanales',
                'precio' => 45.0,
                'costo' => 18.0,
                'stock_actual' => 48.0,
                'stock_minimo' => 12.0,
                'moneda' => 'VES',
                'tasa_iva' => 16.0,
                'unidad_medida' => 'unidad',
                'estacion' => 'barra',
            ],
        ],
        'productos_compuestos' => [
            [
                'nombre' => 'Pizza Margherita Familiar',
                'sku' => 'PROD-PIZZA-MARG',
                'categoria' => 'Pizzas & Pastas',
                'precio' => 180.0,
                'moneda' => 'VES',
                'tasa_iva' => 16.0,
                'estacion' => 'cocina',
                'unidad_medida' => 'unidad',
                'permite_notas' => true,
                'ingredientes' => [
                    [
                        'sku' => 'RM-FLOUR',
                        'cantidad' => 0.35,
                        'rendimiento' => 1.0,
                    ],
                    [
                        'sku' => 'RM-MOZZARELLA',
                        'cantidad' => 0.25,
                        'rendimiento' => 1.0,
                    ],
                    [
                        'sku' => 'RM-TOMATO-SAUCE',
                        'cantidad' => 0.15,
                        'rendimiento' => 1.0,
                    ],
                ],
            ],
        ],
    ]);

    $result = $service->importFromJson($json, [
        'update_existing' => true,
        'user_id' => $admin->id,
    ]);

    expect($result['success'])->toBeTrue()
        ->and($result['raw_materials_count'])->toBe(3)
        ->and($result['simple_products_count'])->toBe(1)
        ->and($result['compound_products_count'])->toBe(1)
        ->and($result['recipes_count'])->toBe(3);

    // Verify raw materials
    $flour = Product::where('sku', 'RM-FLOUR')->first();
    expect($flour)->not->toBeNull()
        ->and($flour->inventory_type)->toBe(Product::TYPE_RAW_MATERIAL)
        ->and((float) $flour->current_stock)->toEqual(50.0)
        ->and((float) $flour->cost)->toEqual(25.0);

    // Verify simple product
    $beer = Product::where('sku', 'PROD-IPA-330')->first();
    expect($beer)->not->toBeNull()
        ->and($beer->inventory_type)->toBe(Product::TYPE_SIMPLE)
        ->and((float) $beer->price)->toEqual(45.0)
        ->and((float) $beer->cost)->toEqual(18.0)
        ->and((float) $beer->current_stock)->toEqual(48.0)
        ->and($beer->category->name)->toBe('Cervezas Artesanales');

    // Verify compound product and ingredients
    $pizza = Product::where('sku', 'PROD-PIZZA-MARG')->first();
    expect($pizza)->not->toBeNull()
        ->and($pizza->inventory_type)->toBe(Product::TYPE_COMPOUND)
        ->and((float) $pizza->price)->toEqual(180.0)
        ->and($pizza->category->name)->toBe('Pizzas & Pastas');

    $recipes = Recipe::where('product_id', $pizza->id)->get();
    expect($recipes)->toHaveCount(3);

    // Cost calculation:
    // Flour: 0.35 * 25.0 = 8.75
    // Mozzarella: 0.25 * 90.0 = 22.50
    // Tomato Sauce: 0.15 * 30.0 = 4.50
    // Total = 35.75
    $pizza->refresh();
    expect((float) $pizza->cost)->toEqual(35.75);

    // Theoretical stock based on ingredients:
    // Flour: 50 / 0.35 = 142
    // Mozzarella: 20 / 0.25 = 80
    // Sauce: 15 / 0.15 = 100
    // Limiting ingredient is Mozzarella -> 80
    expect($pizza->getCurrentStock())->toEqual(80.0);
});

test('supports English and generic flat product lists in JSON', function () {
    $service = app(CatalogImportService::class);

    $json = json_encode([
        'products' => [
            [
                'name' => 'Carne Mechada',
                'sku' => 'RM-MECHADA',
                'inventory_type' => 'raw_material',
                'cost' => 110.0,
                'stock' => 15.0,
                'unit_of_measure' => 'kg',
            ],
            [
                'name' => 'Arepa Sifrina',
                'sku' => 'PROD-AREPA-SIFRINA',
                'inventory_type' => 'compound_product',
                'price' => 75.0,
                'recipes' => [
                    [
                        'sku' => 'RM-MECHADA',
                        'quantity' => 0.12,
                        'yield_factor' => 1.0,
                    ],
                ],
            ],
        ],
    ]);

    $result = $service->importFromJson($json);

    expect($result['success'])->toBeTrue()
        ->and($result['raw_materials_count'])->toBe(1)
        ->and($result['compound_products_count'])->toBe(1);

    $arepa = Product::where('sku', 'PROD-AREPA-SIFRINA')->first();
    expect($arepa)->not->toBeNull()
        ->and((float) $arepa->cost)->toEqual(round(0.12 * 110.0, 2));
});

test('generates sample template and exports catalog as valid json', function () {
    $service = app(CatalogImportService::class);

    $template = $service->getSampleTemplate();
    expect($template)->toHaveKeys(['categorias', 'materias_primas', 'productos_simples', 'productos_compuestos']);

    $export = $service->exportCatalog();
    expect($export)->toHaveKeys(['categorias', 'materias_primas', 'productos_simples', 'productos_compuestos']);
});

test('import, export and template catalog json endpoints work on admin panel', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::where('email', 'admin@restaurant.com')->first();
    $waiter = User::where('email', 'mesero@restaurant.com')->first();

    $this->actingAs($admin)
        ->get('/admin/products')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Index')
            ->where('can_manage_catalog', true)
        );

    $this->actingAs($admin)
        ->get('/admin/raw-materials')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/RawMaterials/Index')
            ->where('can_manage_catalog', true)
        );

    $templateResp = $this->actingAs($admin)->get('/admin/catalog/template');
    $templateResp->assertSuccessful();
    expect($templateResp->streamedContent())->toContain('productos_compuestos');

    $exportResp = $this->actingAs($admin)->get('/admin/catalog/export');
    $exportResp->assertSuccessful();
    expect($exportResp->streamedContent())->toContain('categorias');

    $jsonPayload = json_encode([
        'materias_primas' => [
            ['nombre' => 'Queso Llanero HTTP', 'codigo' => 'RM-QUESO-HTTP', 'unidad' => 'kg', 'costo' => 90.0, 'stock' => 10.0],
        ],
        'productos_simples' => [
            ['nombre' => 'Malta HTTP', 'sku' => 'PROD-MALTA-HTTP', 'precio' => 35.0, 'costo' => 15.0, 'stock' => 24.0],
        ],
    ]);

    $this->actingAs($admin)
        ->post('/admin/catalog/import', [
            'json_text' => $jsonPayload,
            'update_existing' => true,
        ])
        ->assertRedirect();

    expect(Product::where('sku', 'RM-QUESO-HTTP')->exists())->toBeTrue()
        ->and(Product::where('sku', 'PROD-MALTA-HTTP')->exists())->toBeTrue();

    $this->actingAs($waiter)
        ->post('/admin/catalog/import', ['json_text' => $jsonPayload])
        ->assertForbidden();
});
