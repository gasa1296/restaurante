<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Create permissions
        $permissions = [
            'pos.view-tables',
            'pos.create-order',
            'pos.register-customer',
            'pos.view-order-total',
            'pos.print-prebill',
            'pos.charge-order',
            'pos.open-close-cash',
            'pos.modify-sent-order',
            'pos.void-order',
            'kds.view-kitchen',
            'kds.view-bar',
            'kds.update-status',
            'inventory.adjust-stock',
            'catalog.manage',
            'reports.view-stats',
            'settings.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        // Refresh cache so newly created permissions are discovered
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 2. Define role permissions mapping
        $rolePermissions = [
            'admin' => $permissions,
            'manager' => [
                'pos.view-tables',
                'pos.create-order',
                'pos.register-customer',
                'pos.view-order-total',
                'pos.print-prebill',
                'pos.charge-order',
                'pos.open-close-cash',
                'pos.modify-sent-order',
                'pos.void-order',
                'kds.view-kitchen',
                'kds.view-bar',
                'kds.update-status',
                'inventory.adjust-stock',
                'catalog.manage',
                'reports.view-stats',
            ],
            'cashier' => [
                'pos.view-tables',
                'pos.create-order',
                'pos.register-customer',
                'pos.view-order-total',
                'pos.print-prebill',
                'pos.charge-order',
                'pos.open-close-cash',
            ],
            'waiter' => [
                'pos.view-tables',
                'pos.create-order',
                'pos.register-customer',
                'pos.view-order-total',
            ],
            'cook' => [
                'kds.view-kitchen',
                'kds.update-status',
            ],
            'bartender' => [
                'kds.view-bar',
                'kds.update-status',
            ],
        ];

        foreach ($rolePermissions as $roleName => $perms) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions($perms);
        }

        // 3. Create default users for each role
        $defaultUsers = [
            [
                'name' => 'Administrador General',
                'email' => 'admin@restaurant.com',
                'password' => Hash::make('password'),
                'pin_code' => '1111',
                'role' => 'admin',
            ],
            [
                'name' => 'Carlos Encargado',
                'email' => 'encargado@restaurant.com',
                'password' => Hash::make('password'),
                'pin_code' => '2222',
                'role' => 'manager',
            ],
            [
                'name' => 'Lucía Cajera',
                'email' => 'cajero@restaurant.com',
                'password' => Hash::make('password'),
                'pin_code' => '3333',
                'role' => 'cashier',
            ],
            [
                'name' => 'Mateo Mesero',
                'email' => 'mesero@restaurant.com',
                'password' => Hash::make('password'),
                'pin_code' => '4444',
                'role' => 'waiter',
            ],
            [
                'name' => 'Chef Rodrigo',
                'email' => 'cocinero@restaurant.com',
                'password' => Hash::make('password'),
                'pin_code' => '5555',
                'role' => 'cook',
            ],
            [
                'name' => 'Valentina Bartender',
                'email' => 'bartender@restaurant.com',
                'password' => Hash::make('password'),
                'pin_code' => '6666',
                'role' => 'bartender',
            ],
        ];

        foreach ($defaultUsers as $userData) {
            $role = $userData['role'];
            unset($userData['role']);

            $user = User::updateOrCreate(
                ['email' => $userData['email']],
                $userData
            );

            $user->syncRoles([$role]);
        }
    }
}
