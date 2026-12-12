<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->can('pos.view-tables') || $user->can('reports.view-stats'));
    }

    public function view(User $user, Order $order): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('pos.create-order');
    }

    public function update(User $user, Order $order): bool
    {
        if (! $user->is_active) {
            return false;
        }

        // Paid or invoiced orders are fiscally immutable
        if ($order->status === Order::STATUS_PAID || $order->invoice()->exists()) {
            return false;
        }

        return $user->can('pos.modify-sent-order') || $user->can('catalog.manage');
    }

    public function delete(User $user, Order $order): bool
    {
        if (! $user->is_active) {
            return false;
        }

        // Never allow deleting orders that already have a fiscal invoice or prebill
        if ($order->status === Order::STATUS_PAID || $order->invoice()->exists() || $order->prebills()->exists()) {
            return false;
        }

        return $user->can('pos.void-order');
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
