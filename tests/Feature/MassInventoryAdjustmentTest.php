<?php

use App\Actions\Inventory\MassInventoryAdjustmentAction;
use App\Models\RawMaterial;
use App\Models\User;
use Database\Seeders\CatalogAndInventorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        CatalogAndInventorySeeder::class,
    ]);

    $this->admin = User::where('email', 'admin@restaurant.com')->first();
});

test('mass inventory adjustment updates multiple raw materials atomically', function () {
    $mat1 = RawMaterial::where('code', 'RM-BUN')->first(); // Initial 120.0
    $mat2 = RawMaterial::where('code', 'RM-CHEDDAR')->first(); // Initial 15.0
    $mat3 = RawMaterial::where('code', 'RM-BEEF')->first(); // Initial 50.0

    $action = app(MassInventoryAdjustmentAction::class);

    $items = [
        [
            'item_type' => 'raw_material',
            'id' => $mat1->id,
            'counted_stock' => 115.0, // Faltante (-5)
            'notes' => 'Merma por panes rotos',
        ],
        [
            'item_type' => 'raw_material',
            'id' => $mat2->id,
            'counted_stock' => 17.5, // Sobrante (+2.5)
            'notes' => 'Ajuste de inventario sobrante',
        ],
        [
            'item_type' => 'raw_material',
            'id' => $mat3->id,
            'counted_stock' => 50.0, // Sin cambios
            'notes' => 'Conteo coincide',
        ],
    ];

    $result = $action->execute($items, $this->admin);

    expect($result['total_items'])->toEqual(3)
        ->and($result['adjusted_items'])->toEqual(2);

    // Verify mat1 (115.0)
    $mat1->refresh();
    expect((float) $mat1->current_stock)->toEqual(115.0);

    // Verify mat2 (17.5)
    $mat2->refresh();
    expect((float) $mat2->current_stock)->toEqual(17.5);

    // Verify mat3 untouched
    $mat3->refresh();
    expect((float) $mat3->current_stock)->toEqual(50.0);
});
