<?php

namespace App\Policies;

use App\Models\Area;
use App\Models\User;

class AreaPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->can('catalog.manage') || $user->can('pos.view-tables'));
    }

    public function view(User $user, Area $area): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function update(User $user, Area $area): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function delete(User $user, Area $area): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }
}
