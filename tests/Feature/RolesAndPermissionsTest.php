<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Panel;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('roles and permissions are seeded properly', function () {
    $expectedRoles = ['admin', 'manager', 'cashier', 'waiter', 'cook', 'bartender'];

    foreach ($expectedRoles as $roleName) {
        expect(Role::where('name', $roleName)->exists())->toBeTrue();
    }

    $waiter = User::where('email', 'mesero@restaurant.com')->first();
    expect($waiter)->not->toBeNull()
        ->and($waiter->hasRole('waiter'))->toBeTrue()
        ->and($waiter->can('pos.create-order'))->toBeTrue()
        ->and($waiter->can('pos.charge-order'))->toBeFalse()
        ->and($waiter->can('inventory.adjust-stock'))->toBeFalse();

    $cashier = User::where('email', 'cajero@restaurant.com')->first();
    expect($cashier)->not->toBeNull()
        ->and($cashier->hasRole('cashier'))->toBeTrue()
        ->and($cashier->can('pos.print-prebill'))->toBeTrue()
        ->and($cashier->can('pos.charge-order'))->toBeTrue()
        ->and($cashier->can('pos.modify-sent-order'))->toBeFalse();

    $manager = User::where('email', 'encargado@restaurant.com')->first();
    expect($manager)->not->toBeNull()
        ->and($manager->hasRole('manager'))->toBeTrue()
        ->and($manager->can('pos.modify-sent-order'))->toBeTrue()
        ->and($manager->can('inventory.adjust-stock'))->toBeTrue();

    $cook = User::where('email', 'cocinero@restaurant.com')->first();
    expect($cook)->not->toBeNull()
        ->and($cook->hasRole('cook'))->toBeTrue()
        ->and($cook->can('kds.view-kitchen'))->toBeTrue()
        ->and($cook->can('kds.view-bar'))->toBeFalse();

    $bartender = User::where('email', 'bartender@restaurant.com')->first();
    expect($bartender)->not->toBeNull()
        ->and($bartender->hasRole('bartender'))->toBeTrue()
        ->and($bartender->can('kds.view-bar'))->toBeTrue()
        ->and($bartender->can('kds.view-kitchen'))->toBeFalse();
});

test('only admin and manager can access filament panel', function () {
    $panel = new Panel;

    $admin = User::where('email', 'admin@restaurant.com')->first();
    $manager = User::where('email', 'encargado@restaurant.com')->first();
    $waiter = User::where('email', 'mesero@restaurant.com')->first();

    expect($admin->canAccessPanel($panel))->toBeTrue()
        ->and($manager->canAccessPanel($panel))->toBeTrue()
        ->and($waiter->canAccessPanel($panel))->toBeFalse();

    $admin->is_active = false;
    expect($admin->canAccessPanel($panel))->toBeFalse();
});
