<?php

namespace App\Actions\Shifts;

use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\Invoice;

class GetShiftSummaryAction
{
    /**
     * Compile complete shift report (Corte Z) with breakdown by payment method, movements and discrepancies.
     *
     * @return array<string, mixed>
     */
    public function execute(CashShift $shift): array
    {
        $invoices = Invoice::where('cash_shift_id', $shift->id)->get();

        $grossSales = (float) $invoices->sum('total');
        $netSales = (float) $invoices->sum('subtotal');
        $taxTotal = (float) $invoices->sum('tax');
        $tipTotal = (float) $invoices->sum('tip');

        // Sales by payment method
        $methodsBreakdown = [];
        $cashSales = 0.0;

        foreach ($invoices as $invoice) {
            if ($invoice->payment_method === Invoice::METHOD_SPLIT && ! empty($invoice->payment_breakdown['payments'])) {
                foreach ($invoice->payment_breakdown['payments'] as $sub) {
                    $method = (string) ($sub['method'] ?? 'other');
                    $lineTotal = (float) ($sub['amount'] ?? 0);
                    $lineReceived = (float) ($sub['received_amount'] ?? $lineTotal);

                    if (! isset($methodsBreakdown[$method])) {
                        $methodsBreakdown[$method] = [
                            'count' => 0,
                            'total' => 0.0,
                            'received' => 0.0,
                        ];
                    }

                    $methodsBreakdown[$method]['count']++;
                    $methodsBreakdown[$method]['total'] += $lineTotal;
                    $methodsBreakdown[$method]['received'] += $lineReceived;

                    if ($method === Invoice::METHOD_CASH) {
                        $cashSales += $lineTotal;
                    }
                }

                if (! isset($methodsBreakdown[Invoice::METHOD_SPLIT])) {
                    $methodsBreakdown[Invoice::METHOD_SPLIT] = [
                        'count' => 0,
                        'total' => 0.0,
                        'received' => 0.0,
                    ];
                }
                $methodsBreakdown[Invoice::METHOD_SPLIT]['count']++;
                $methodsBreakdown[Invoice::METHOD_SPLIT]['total'] += (float) $invoice->total;
                $methodsBreakdown[Invoice::METHOD_SPLIT]['received'] += (float) $invoice->received_amount;
            } else {
                $method = (string) $invoice->payment_method;
                if (! isset($methodsBreakdown[$method])) {
                    $methodsBreakdown[$method] = [
                        'count' => 0,
                        'total' => 0.0,
                        'received' => 0.0,
                    ];
                }

                $methodsBreakdown[$method]['count']++;
                $methodsBreakdown[$method]['total'] += (float) $invoice->total;
                $methodsBreakdown[$method]['received'] += (float) $invoice->received_amount;

                if ($method === Invoice::METHOD_CASH) {
                    $cashSales += (float) $invoice->total;
                }
            }
        }

        // Manual cash entries and exits
        $movements = $shift->movements()->with('user')->get();
        $manualIn = (float) $movements->where('type', CashMovement::TYPE_IN)->sum('amount');
        $manualOut = (float) $movements->where('type', CashMovement::TYPE_OUT)->sum('amount');

        // Expected cash = initial + cash sales + manual in - manual out
        $expectedCash = round($shift->initial_amount + $cashSales + $manualIn - $manualOut, 2);
        $actualCash = $shift->actual_cash;
        $difference = $actualCash !== null ? round($actualCash - $expectedCash, 2) : 0.0;

        return [
            'shift_id' => $shift->id,
            'cashier_name' => $shift->user->name,
            'cashier_email' => $shift->user->email,
            'status' => $shift->status,
            'opened_at' => $shift->opened_at->toIso8601String(),
            'closed_at' => $shift->closed_at?->toIso8601String(),
            'notes' => $shift->notes,
            'initial_amount' => (float) $shift->initial_amount,
            'cash_sales' => $cashSales,
            'manual_entries' => $manualIn,
            'manual_exits' => $manualOut,
            'expected_cash' => $expectedCash,
            'actual_cash' => $actualCash,
            'difference' => $difference,
            'is_balanced' => $actualCash !== null && abs($difference) < 0.01,
            'is_surplus' => $difference > 0.01,
            'is_shortage' => $difference < -0.01,
            'financials' => [
                'gross_sales' => $grossSales,
                'net_sales' => $netSales,
                'tax_total' => $taxTotal,
                'tip_total' => $tipTotal,
                'total_invoices' => $invoices->count(),
                'by_method' => $methodsBreakdown,
            ],
            'movements' => $movements->map(fn ($m) => [
                'id' => $m->id,
                'type' => $m->type,
                'amount' => $m->amount,
                'reason' => $m->reason,
                'user' => $m->user->name,
                'created_at' => $m->created_at->toIso8601String(),
            ]),
        ];
    }
}
