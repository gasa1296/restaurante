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
     * Record a manual cash movement (entry or exit) atomically in the active cash shift.
     */
    public function execute(
        CashShift $shift,
        User $user,
        string $type,
        float $amount,
        string $reason,
        ?string $notes = null
    ): CashMovement {
        if (! in_array($type, [CashMovement::TYPE_IN, CashMovement::TYPE_OUT], true)) {
            throw new InvalidArgumentException("Tipo de movimiento inválido: [{$type}]. Use 'in' o 'out'.");
        }

        if ($amount <= 0.0) {
            throw new InvalidArgumentException('El monto del movimiento debe ser superior a cero.');
        }

        return DB::transaction(function () use ($shift, $user, $type, $amount, $reason, $notes): CashMovement {
            /** @var CashShift $lockedShift */
            $lockedShift = CashShift::query()
                ->whereKey($shift->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedShift->status !== CashShift::STATUS_OPEN) {
                throw new InvalidArgumentException("No se pueden registrar movimientos en un turno cerrado (Turno #{$lockedShift->id}).");
            }

            $movement = CashMovement::create([
                'cash_shift_id' => $lockedShift->id,
                'user_id' => $user->id,
                'type' => $type,
                'amount' => round($amount, 2),
                'reason' => $reason,
                'notes' => $notes,
            ]);

            $adjustment = ($type === CashMovement::TYPE_IN) ? $amount : -$amount;
            $lockedShift->update([
                'expected_cash' => round($lockedShift->expected_cash + $adjustment, 2),
            ]);

            return $movement;
        });
    }
}
