<?php

namespace App\Policies;

use App\Models\RawMaterial;
use App\Models\User;

class RawMaterialPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function view(User $user, RawMaterial $rawMaterial): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function update(User $user, RawMaterial $rawMaterial): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function delete(User $user, RawMaterial $rawMaterial): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }
}
