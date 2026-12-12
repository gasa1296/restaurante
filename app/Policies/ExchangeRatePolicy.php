<?php

namespace App\Policies;

use App\Models\ExchangeRate;
use App\Models\User;

class ExchangeRatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->can('settings.manage') || $user->can('reports.view-stats') || $user->can('catalog.manage'));
    }

    public function view(User $user, ExchangeRate $exchangeRate): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active && ($user->can('settings.manage') || $user->can('catalog.manage'));
    }

    public function update(User $user, ExchangeRate $exchangeRate): bool
    {
        return $user->is_active && ($user->can('settings.manage') || $user->can('catalog.manage'));
    }

    public function delete(User $user, ExchangeRate $exchangeRate): bool
    {
        return $user->is_active && $user->can('settings.manage');
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_active && $user->can('settings.manage');
    }
}
