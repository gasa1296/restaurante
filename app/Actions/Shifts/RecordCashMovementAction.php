<?php

namespace App\Actions\Shifts;

use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RecordCashMovementAction
{
    /**
     * Record a manual cash movement (entry or exit) in the active cash shift.
     */
    public function execute(
        CashShift $shift,
        User $user,
        string $type,
        float $amount,
        string $reason,
        ?string $notes = null
    ): CashMovement {
        if ($shift->status !== CashShift::STATUS_OPEN) {
            throw new InvalidArgumentException("No se pueden registrar movimientos en un turno cerrado (Turno #{$shift->id}).");
        }

        if (! in_array($type, [CashMovement::TYPE_IN, CashMovement::TYPE_OUT], true)) {
            throw new InvalidArgumentException("Tipo de movimiento inválido: [{$type}]. Use 'in' o 'out'.");
        }

        if ($amount <= 0) {
            throw new InvalidArgumentException('El monto del movimiento debe ser superior a cero.');
        }

        return DB::transaction(function () use ($shift, $user, $type, $amount, $reason, $notes) {
            $movement = CashMovement::create([
                'cash_shift_id' => $shift->id,
                'user_id' => $user->id,
                'type' => $type,
                'amount' => $amount,
                'reason' => $reason,
                'notes' => $notes,
            ]);

            // Update expected cash on shift
            $adjustment = ($type === CashMovement::TYPE_IN) ? $amount : -$amount;
            $shift->update([
                'expected_cash' => round($shift->expected_cash + $adjustment, 2),
            ]);

            return $movement;
        });
    }
}
