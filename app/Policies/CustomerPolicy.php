<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->can('pos.register-customer') || $user->can('catalog.manage'));
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active && ($user->can('pos.register-customer') || $user->can('catalog.manage'));
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->is_active && $user->can('catalog.manage') && ! $customer->invoices()->exists();
    }
}
