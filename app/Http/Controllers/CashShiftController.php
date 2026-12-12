<?php

namespace App\Http\Controllers;

use App\Actions\Shifts\CloseCashShiftAction;
use App\Actions\Shifts\GetShiftSummaryAction;
use App\Actions\Shifts\OpenCashShiftAction;
use App\Actions\Shifts\RecordCashMovementAction;
use App\Http\Requests\Cashier\CloseCashShiftRequest;
use App\Http\Requests\Cashier\OpenCashShiftRequest;
use App\Http\Requests\Cashier\RecordCashMovementRequest;
use App\Models\CashShift;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class CashShiftController extends Controller
{
    public function current(GetShiftSummaryAction $summaryAction): JsonResponse
    {
        $shift = CashShift::open()->latest('id')->first();

        if ($shift === null) {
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

    public function open(OpenCashShiftRequest $request, OpenCashShiftAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validated();

        try {
            $action->execute(
                cashier: $user,
                initialAmount: (float) $validated['initial_amount'],
                notes: $validated['notes'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['shift' => $e->getMessage()]);
        }

        return back();
    }

    public function movement(RecordCashMovementRequest $request, RecordCashMovementAction $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validated();
        $shift = CashShift::open()->latest('id')->firstOrFail();

        try {
            $action->execute(
                shift: $shift,
                user: $user,
                type: (string) $validated['type'],
                amount: (float) $validated['amount'],
                reason: (string) $validated['reason'],
                notes: $validated['notes'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['shift' => $e->getMessage()]);
        }

        return back();
    }

    public function close(CloseCashShiftRequest $request, CloseCashShiftAction $action): RedirectResponse
    {
        $validated = $request->validated();
        $shift = CashShift::open()->latest('id')->firstOrFail();

        try {
            $action->execute(
                shift: $shift,
                actualCash: (float) $validated['actual_cash'],
                notes: $validated['notes'] ?? null
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['shift' => $e->getMessage()]);
        }

        return back();
    }

    public function summary(CashShift $shift, GetShiftSummaryAction $action): JsonResponse
    {
        Gate::authorize('view', $shift);

        return response()->json($action->execute($shift));
    }
}
