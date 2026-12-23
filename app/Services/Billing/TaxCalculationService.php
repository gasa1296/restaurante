<?php

namespace App\Services\Billing;

use App\Models\Invoice;

class TaxCalculationService
{
    public const IGTF_RATE = 3.0;

    /**
     * Resolve Venezuelan SENIAT tax code letter: (E) Exento, (R) Reducida 8%, (G) General 16%, (A) Adicional/Suntuaria 31%.
     */
    public function resolveTaxCode(float $taxRate): string
    {
        if ($taxRate <= 0.0) {
            return 'E';
        }

        if ($taxRate <= 8.0) {
            return 'R';
        }

        if ($taxRate <= 16.0) {
            return 'G';
        }

        return 'A';
    }

    /**
     * Extract included Venezuelan IVA and net taxable base from a tax-inclusive subtotal (LIVA).
     *
     * Formula: Base = Subtotal / (1 + rate / 100); IVA = Subtotal - Base.
     *
     * @return array{taxable_base: float, tax: float}
     */
    public function extractIncludedTax(float $subtotal, float $taxRate): array
    {
        $subtotal = round(max(0.0, $subtotal), 2);

        if ($subtotal <= 0.0 || $taxRate <= 0.0) {
            return [
                'taxable_base' => 0.0,
                'tax' => 0.0,
            ];
        }

        $taxableBase = round($subtotal / (1 + ($taxRate / 100)), 2);
        $tax = round($subtotal - $taxableBase, 2);

        return [
            'taxable_base' => $taxableBase,
            'tax' => $tax,
        ];
    }

    /**
     * Compute full Venezuelan fiscal tax breakdown (SENIAT Providencia 0071, LIVA & IGTF).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>|null  $payments
     * @return array{
     *     tax_included: bool,
     *     exempt_amount: float,
     *     taxable_base_general: float,
     *     tax_rate_general: float,
     *     tax_amount_general: float,
     *     taxable_base_reduced: float,
     *     tax_rate_reduced: float,
     *     tax_amount_reduced: float,
     *     taxable_base_additional: float,
     *     tax_rate_additional: float,
     *     tax_amount_additional: float,
     *     taxable_base_total: float,
     *     subtotal_without_tax: float,
     *     total_iva: float,
     *     discount: float,
     *     tip: float,
     *     igtf_rate: float,
     *     igtf_base: float,
     *     igtf_amount: float,
     *     grand_total_with_igtf: float
     * }
     */
    public function computeTaxBreakdown(
        array $items,
        float $subtotal,
        float $tax,
        float $discount = 0.0,
        float $tip = 0.0,
        float $total = 0.0,
        string $paymentMethod = Invoice::METHOD_CASH,
        ?array $payments = null,
        bool $applyIgtf = true
    ): array {
        $exemptAmount = 0.0;
        $taxableBaseGeneral = 0.0;
        $taxAmountGeneral = 0.0;
        $taxableBaseReduced = 0.0;
        $taxAmountReduced = 0.0;
        $taxableBaseAdditional = 0.0;
        $taxAmountAdditional = 0.0;

        if (! empty($items)) {
            foreach ($items as $item) {
                $rate = (float) ($item['tax_rate'] ?? 16.0);
                $itemSub = (float) ($item['subtotal'] ?? ((float) ($item['unit_price'] ?? 0) * (int) ($item['quantity'] ?? 1)));

                if ($rate <= 0.0) {
                    $exemptAmount += $itemSub;
                } else {
                    if (isset($item['tax'])) {
                        $itemTax = round((float) $item['tax'], 2);
                        $itemNetBase = max(0.0, round($itemSub - $itemTax, 2));
                    } else {
                        $extracted = $this->extractIncludedTax($itemSub, $rate);
                        $itemNetBase = $extracted['taxable_base'];
                        $itemTax = $extracted['tax'];
                    }

                    if ($rate <= 8.0) {
                        $taxableBaseReduced += $itemNetBase;
                        $taxAmountReduced += $itemTax;
                    } elseif ($rate <= 16.0) {
                        $taxableBaseGeneral += $itemNetBase;
                        $taxAmountGeneral += $itemTax;
                    } else {
                        $taxableBaseAdditional += $itemNetBase;
                        $taxAmountAdditional += $itemTax;
                    }
                }
            }
        } else {
            if ($tax > 0.0) {
                $taxableBaseGeneral = max(0.0, round($subtotal - $tax, 2));
                $taxAmountGeneral = $tax;
            } else {
                $exemptAmount = $subtotal;
            }
        }

        // Proportionally adjust tax buckets when an order-level discount applies
        if ($discount > 0.0 && $subtotal > 0.0) {
            $ratio = max(0.0, min(1.0, ($subtotal - $discount) / $subtotal));
            $exemptAmount *= $ratio;
            $taxableBaseGeneral *= $ratio;
            $taxAmountGeneral *= $ratio;
            $taxableBaseReduced *= $ratio;
            $taxAmountReduced *= $ratio;
            $taxableBaseAdditional *= $ratio;
            $taxAmountAdditional *= $ratio;
        }

        $exemptAmount = round($exemptAmount, 2);
        $taxableBaseGeneral = round($taxableBaseGeneral, 2);
        $taxAmountGeneral = round($taxAmountGeneral, 2);
        $taxableBaseReduced = round($taxableBaseReduced, 2);
        $taxAmountReduced = round($taxAmountReduced, 2);
        $taxableBaseAdditional = round($taxableBaseAdditional, 2);
        $taxAmountAdditional = round($taxAmountAdditional, 2);
        $taxableBaseTotal = round($taxableBaseGeneral + $taxableBaseReduced + $taxableBaseAdditional, 2);
        $subtotalWithoutTax = round($exemptAmount + $taxableBaseTotal, 2);
        $totalIva = round($taxAmountGeneral + $taxAmountReduced + $taxAmountAdditional, 2);

        $igtfBase = $applyIgtf ? $this->calculateIgtfBase($total, $paymentMethod, $payments) : 0.0;
        $igtfAmount = $applyIgtf ? round($igtfBase * (self::IGTF_RATE / 100), 2) : 0.0;

        return [
            'tax_included' => true,
            'exempt_amount' => $exemptAmount,
            'taxable_base_general' => $taxableBaseGeneral,
            'tax_rate_general' => 16.0,
            'tax_amount_general' => $taxAmountGeneral,
            'taxable_base_reduced' => $taxableBaseReduced,
            'tax_rate_reduced' => 8.0,
            'tax_amount_reduced' => $taxAmountReduced,
            'taxable_base_additional' => $taxableBaseAdditional,
            'tax_rate_additional' => 31.0,
            'tax_amount_additional' => $taxAmountAdditional,
            'taxable_base_total' => $taxableBaseTotal,
            'subtotal_without_tax' => $subtotalWithoutTax,
            'total_iva' => $totalIva > 0.0 || ! empty($items) ? $totalIva : round($tax, 2),
            'discount' => round($discount, 2),
            'tip' => round($tip, 2),
            'igtf_rate' => self::IGTF_RATE,
            'igtf_base' => $igtfBase,
            'igtf_amount' => $igtfAmount,
            'grand_total_with_igtf' => round($total + $igtfAmount, 2),
        ];
    }

    /**
     * Calculate IGTF (3%) taxable base for foreign currency payments.
     *
     * @param  array<int, array<string, mixed>>|null  $payments
     */
    public function calculateIgtfBase(float $total, string $paymentMethod, ?array $payments = null): float
    {
        $foreignMethods = [
            Invoice::METHOD_CASH_USD,
            Invoice::METHOD_CASH_EUR,
            Invoice::METHOD_BINANCE_PAY,
        ];

        $igtfBase = 0.0;

        if (in_array($paymentMethod, $foreignMethods, true)) {
            $igtfBase = $total;
        } elseif ($paymentMethod === Invoice::METHOD_SPLIT && is_array($payments)) {
            foreach ($payments as $p) {
                if (in_array($p['method'] ?? '', $foreignMethods, true)) {
                    $igtfBase += (float) ($p['amount'] ?? 0);
                }
            }
        }

        return round($igtfBase, 2);
    }
}
