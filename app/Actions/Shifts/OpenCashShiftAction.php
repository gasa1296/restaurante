<?php

namespace App\Actions\Shifts;

use App\Models\CashShift;
use App\Models\User;
use InvalidArgumentException;

class OpenCashShiftAction
{
    public function execute(User $cashier, float $initialAmount = 0.0, ?string $notes = null): CashShift
    {
        $existingOpen = CashShift::where('user_id', $cashier->id)
            ->where('status', CashShift::STATUS_OPEN)
            ->first();

        if ($existingOpen) {
            throw new InvalidArgumentException("El cajero {$cashier->name} ya tiene un turno de caja abierto (Turno #{$existingOpen->id}).");
        }

        return CashShift::create([
            'user_id' => $cashier->id,
            'initial_amount' => $initialAmount,
            'expected_cash' => $initialAmount,
            'status' => CashShift::STATUS_OPEN,
            'opened_at' => now(),
            'notes' => $notes,
        ]);
    }
}
