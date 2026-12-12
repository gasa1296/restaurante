<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->can('catalog.manage') || $user->can('pos.view-tables'));
    }

    public function view(User $user, Category $category): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function update(User $user, Category $category): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function delete(User $user, Category $category): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_active && $user->can('catalog.manage');
    }
}
