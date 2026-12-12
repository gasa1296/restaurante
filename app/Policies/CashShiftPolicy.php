<?php

namespace App\Policies;

use App\Models\CashShift;
use App\Models\User;

class CashShiftPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->can('pos.open-close-cash') || $user->can('reports.view-stats'));
    }

    public function view(User $user, CashShift $shift): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->can('reports.view-stats')) {
            return true;
        }

        return $user->can('pos.open-close-cash') && $shift->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('pos.open-close-cash');
    }

    public function update(User $user, CashShift $shift): bool
    {
        return $this->view($user, $shift) && $shift->status === CashShift::STATUS_OPEN;
    }
}
