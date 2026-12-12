<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->can('catalog.manage') || $user->can('pos.view-tables'));
    }

    public function view(User $user, Product $product): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function update(User $user, Product $product): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function updateStock(User $user, Product $product): bool
    {
        return $user->is_active && $user->can('inventory.adjust-stock') && $product->isDirectStockManaged();
    }

    public function delete(User $user, Product $product): bool
    {
        if (! $user->is_active || ! $user->can('catalog.manage')) {
            return false;
        }

        return ! $product->orderItems()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }
}
