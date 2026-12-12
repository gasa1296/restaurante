<?php

namespace App\Actions\Shifts;

use App\Models\CashShift;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CloseCashShiftAction
{
    public function execute(CashShift $shift, float $actualCash, ?string $notes = null): CashShift
    {
        return DB::transaction(function () use ($shift, $actualCash, $notes): CashShift {
            /** @var CashShift $lockedShift */
            $lockedShift = CashShift::query()
                ->whereKey($shift->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedShift->status === CashShift::STATUS_CLOSED) {
                throw new InvalidArgumentException("El turno de caja #{$lockedShift->id} ya se encuentra cerrado.");
            }

            $expectedCash = $lockedShift->calculateExpectedCash();
            $difference = round($actualCash - $expectedCash, 2);

            $lockedShift->update([
                'expected_cash' => $expectedCash,
                'actual_cash' => round($actualCash, 2),
                'difference' => $difference,
                'status' => CashShift::STATUS_CLOSED,
                'closed_at' => now(),
                'notes' => $notes ?? $lockedShift->notes,
            ]);

            return $lockedShift->fresh() ?? $lockedShift;
        });
    }
}
