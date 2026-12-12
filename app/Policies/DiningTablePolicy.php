<?php

namespace App\Policies;

use App\Models\DiningTable;
use App\Models\User;

class DiningTablePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->can('catalog.manage') || $user->can('pos.view-tables'));
    }

    public function view(User $user, DiningTable $diningTable): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function update(User $user, DiningTable $diningTable): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function delete(User $user, DiningTable $diningTable): bool
    {
        return $user->is_active
            && $user->can('catalog.manage')
            && ! $diningTable->activeOrders()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }
}
