<?php

namespace App\Http\Controllers;

use App\Actions\Shifts\CloseCashShiftAction;
use App\Actions\Shifts\GetShiftSummaryAction;
use App\Actions\Shifts\OpenCashShiftAction;
use App\Actions\Shifts\RecordCashMovementAction;
use App\Models\CashShift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CashShiftController extends Controller
{
    public function current(GetShiftSummaryAction $summaryAction): JsonResponse
    {
        $shift = CashShift::open()->latest()->first();

        if (! $shift) {
            return response()->json([
                'has_open_shift' => false,
                'shift' => null,
            ]);
        }

        return response()->json([
            'has_open_shift' => true,
            'shift' => $summaryAction->execute($shift),
        ]);
    }

    public function open(Request $request, OpenCashShiftAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'initial_amount' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $user = $request->user();

        $action->execute(
            cashier: $user,
            initialAmount: (float) $validated['initial_amount'],
            notes: $validated['notes'] ?? null
        );

        return back();
    }

    public function movement(Request $request, RecordCashMovementAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|in:in,out',
            'amount' => 'required|numeric|min:0.01',
            'reason' => 'required|string|max:255',
            'notes' => 'nullable|string',
        ]);

        $shift = CashShift::open()->latest()->firstOrFail();
        $user = $request->user();

        $action->execute(
            shift: $shift,
            user: $user,
            type: $validated['type'],
            amount: (float) $validated['amount'],
            reason: $validated['reason'],
            notes: $validated['notes'] ?? null
        );

        return back();
    }

    public function close(Request $request, CloseCashShiftAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'actual_cash' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $shift = CashShift::open()->latest()->firstOrFail();

        $action->execute(
            shift: $shift,
            actualCash: (float) $validated['actual_cash'],
            notes: $validated['notes'] ?? null
        );

        return back();
    }

    public function summary(CashShift $shift, GetShiftSummaryAction $action): JsonResponse
    {
        return response()->json($action->execute($shift));
    }
}
