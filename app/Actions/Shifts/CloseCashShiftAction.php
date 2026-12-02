<?php

namespace App\Actions\Shifts;

use App\Models\CashShift;
use InvalidArgumentException;

class CloseCashShiftAction
{
    public function execute(CashShift $shift, float $actualCash, ?string $notes = null): CashShift
    {
        if ($shift->status === CashShift::STATUS_CLOSED) {
            throw new InvalidArgumentException("El turno de caja #{$shift->id} ya se encuentra cerrado.");
        }

        $expectedCash = $shift->calculateExpectedCash();
        $difference = round($actualCash - $expectedCash, 2);

        $shift->update([
            'expected_cash' => $expectedCash,
            'actual_cash' => $actualCash,
            'difference' => $difference,
            'status' => CashShift::STATUS_CLOSED,
            'closed_at' => now(),
            'notes' => $notes ?? $shift->notes,
        ]);

        return $shift->fresh();
    }
}
