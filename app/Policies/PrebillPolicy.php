<?php

namespace App\Policies;

use App\Models\Prebill;
use App\Models\User;

class PrebillPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->can('reports.view-stats') || $user->can('pos.print-prebill'));
    }

    public function view(User $user, Prebill $prebill): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Prebill $prebill): bool
    {
        return false;
    }

    public function delete(User $user, Prebill $prebill): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
