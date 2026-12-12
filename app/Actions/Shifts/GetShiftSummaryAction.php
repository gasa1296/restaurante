<?php

namespace App\Actions\Shifts;

use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\Invoice;

class GetShiftSummaryAction
{
    /**
     * Compile complete shift report (Corte Z) with non-duplicated breakdown by payment method,
     * split summary, foreign currency totals, movements and discrepancies.
     *
     * @return array<string, mixed>
     */
    public function execute(CashShift $shift): array
    {
        $shift->loadMissing('user');
        $invoices = Invoice::query()->where('cash_shift_id', $shift->id)->get();

        $grossSales = round((float) $invoices->sum('total'), 2);
        $netSales = round((float) $invoices->sum('subtotal'), 2);
        $taxTotal = round((float) $invoices->sum('tax'), 2);
        $tipTotal = round((float) $invoices->sum('tip'), 2);
        $igtfTotal = round((float) $invoices->sum('igtf_amount'), 2);

        // Sales by underlying atomic payment method (never double-counts split invoices)
        $methodsBreakdown = [];
        $splitCount = 0;
        $splitTotal = 0.0;
        $cashSales = 0.0;

        foreach ($invoices as $invoice) {
            if ($invoice->payment_method === Invoice::METHOD_SPLIT && ! empty($invoice->payment_breakdown['payments'])) {
                $splitCount++;
                $splitTotal += (float) $invoice->total;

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
                    $methodsBreakdown[$method]['total'] = round($methodsBreakdown[$method]['total'] + $lineTotal, 2);
                    $methodsBreakdown[$method]['received'] = round($methodsBreakdown[$method]['received'] + $lineReceived, 2);

                    if ($method === Invoice::METHOD_CASH) {
                        $cashSales += $lineTotal;
                    }
                }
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
                $methodsBreakdown[$method]['total'] = round($methodsBreakdown[$method]['total'] + (float) $invoice->total, 2);
                $methodsBreakdown[$method]['received'] = round($methodsBreakdown[$method]['received'] + (float) $invoice->received_amount, 2);

                if ($method === Invoice::METHOD_CASH) {
                    $cashSales += (float) $invoice->total;
                }
            }
        }

        $cashSales = round($cashSales, 2);

        $movements = $shift->movements()->with('user')->get();
        $manualIn = round((float) $movements->where('type', CashMovement::TYPE_IN)->sum('amount'), 2);
        $manualOut = round((float) $movements->where('type', CashMovement::TYPE_OUT)->sum('amount'), 2);

        $expectedCash = round($shift->initial_amount + $cashSales + $manualIn - $manualOut, 2);
        $actualCash = $shift->actual_cash;
        $difference = $actualCash !== null ? round($actualCash - $expectedCash, 2) : 0.0;

        $cashier = $shift->user;

        return [
            'shift_id' => $shift->id,
            'cashier_name' => $cashier !== null ? $cashier->name : 'Cajero',
            'cashier_email' => $cashier !== null ? $cashier->email : '',
            'status' => $shift->status,
            'opened_at' => $shift->opened_at->toIso8601String(),
            'closed_at' => $shift->closed_at?->toIso8601String(),
            'notes' => $shift->notes,
            'initial_amount' => (float) $shift->initial_amount,
            'cash_sales' => $cashSales,
            'foreign_cash_ves' => $shift->getForeignCashSalesTotalVes(),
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
                'igtf_total' => $igtfTotal,
                'total_invoices' => $invoices->count(),
                'by_method' => $methodsBreakdown,
                'split_summary' => [
                    'count' => $splitCount,
                    'total' => round($splitTotal, 2),
                ],
            ],
            'movements' => $movements->map(fn (CashMovement $m): array => [
                'id' => $m->id,
                'type' => $m->type,
                'amount' => $m->amount,
                'reason' => $m->reason,
                'user' => $m->user->name,
                'created_at' => $m->created_at?->toIso8601String(),
            ]),
        ];
    }
}
