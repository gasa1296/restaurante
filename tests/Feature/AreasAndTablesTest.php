<?php

use App\Models\Area;
use App\Models\DiningTable;
use Database\Seeders\AreasAndTablesSeeder;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->seed(AreasAndTablesSeeder::class);
});

test('areas and dining tables are seeded correctly', function () {
    expect(Area::count())->toBe(4);
    expect(DiningTable::count())->toBe(28);
    expect(Schema::hasColumn('dining_tables', 'capacity'))->toBeFalse();

    $mainRoom = Area::where('name', 'Salón Principal')->first();
    expect($mainRoom)->not->toBeNull()
        ->and($mainRoom->diningTables)->toHaveCount(10);

    $terrace = Area::where('name', 'Terraza Exterior')->first();
    expect($terrace)->not->toBeNull()
        ->and($terrace->diningTables)->toHaveCount(8);

    $bar = Area::where('name', 'Barra')->first();
    expect($bar)->not->toBeNull()
        ->and($bar->diningTables)->toHaveCount(6);

    $vip = Area::where('name', 'Área VIP')->first();
    expect($vip)->not->toBeNull()
        ->and($vip->diningTables)->toHaveCount(4);
});

test('table statuses and scopes function properly', function () {
    $availableTables = DiningTable::available()->get();
    expect($availableTables)->toHaveCount(28);

    $firstTable = DiningTable::first();
    $firstTable->update(['status' => DiningTable::STATUS_OCCUPIED]);

    expect(DiningTable::occupied()->count())->toBe(1);
    expect(DiningTable::available()->count())->toBe(27);
    expect($firstTable->area)->toBeInstanceOf(Area::class);
});
