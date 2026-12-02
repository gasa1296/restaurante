<?php

namespace App\Models;

use App\Casts\CentIntegerCast;
use App\Services\Currency\ExchangeRateService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property int|null $cash_shift_id
 * @property int|null $customer_id
 * @property string|null $customer_name
 * @property string|null $customer_identification
 * @property string|null $customer_address
 * @property string|null $customer_phone
 * @property string $invoice_number
 * @property string|null $control_number
 * @property string|null $fiscal_machine_serial
 * @property string|null $issuer_business_name
 * @property string|null $issuer_rif
 * @property string|null $issuer_address
 * @property string $payment_method
 * @property string $payment_condition
 * @property string $currency
 * @property float|null $exchange_rate
 * @property string|null $operation_id
 * @property array<string, mixed>|null $payment_breakdown
 * @property float $exempt_amount
 * @property float $taxable_base
 * @property float $subtotal
 * @property float $discount
 * @property float $tax
 * @property float $tip
 * @property float $igtf_amount
 * @property float $total
 * @property float $received_amount
 * @property float $change_amount
 * @property array<string, mixed>|null $fiscal_data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Order|null $order
 * @property-read CashShift|null $cashShift
 * @property-read Customer|null $customer
 */
#[Fillable([
    'order_id',
    'cash_shift_id',
    'customer_id',
    'customer_name',
    'customer_identification',
    'customer_address',
    'customer_phone',
    'invoice_number',
    'control_number',
    'fiscal_machine_serial',
    'issuer_business_name',
    'issuer_rif',
    'issuer_address',
    'payment_method',
    'payment_condition',
    'currency',
    'exchange_rate',
    'operation_id',
    'payment_breakdown',
    'exempt_amount',
    'taxable_base',
    'subtotal',
    'discount',
    'tax',
    'tip',
    'igtf_amount',
    'total',
    'received_amount',
    'change_amount',
    'fiscal_data',
])]
class Invoice extends Model
{
    public const METHOD_CASH = 'cash';

    public const METHOD_CASH_USD = 'cash_usd';

    public const METHOD_CASH_EUR = 'cash_eur';

    public const METHOD_CARD = 'card';

    public const METHOD_PAGO_MOVIL = 'pago_movil';

    public const METHOD_CASHEA = 'cashea';

    public const METHOD_BINANCE_PAY = 'binance_pay';

    public const METHOD_TRANSFER = 'transfer';

    public const METHOD_SPLIT = 'split';

    public const CONDITION_CASH = 'contado';

    public const CONDITION_CREDIT = 'credito';

    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'cash_shift_id' => 'integer',
            'customer_id' => 'integer',
            'exchange_rate' => CentIntegerCast::class,
            'exempt_amount' => CentIntegerCast::class,
            'taxable_base' => CentIntegerCast::class,
            'subtotal' => CentIntegerCast::class,
            'discount' => CentIntegerCast::class,
            'tax' => CentIntegerCast::class,
            'tip' => CentIntegerCast::class,
            'igtf_amount' => CentIntegerCast::class,
            'total' => CentIntegerCast::class,
            'received_amount' => CentIntegerCast::class,
            'change_amount' => CentIntegerCast::class,
            'payment_breakdown' => 'array',
            'fiscal_data' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Invoice $invoice) {
            $issuer = Setting::getFiscalIssuerData();

            if (empty($invoice->control_number)) {
                $nextSeq = static::query()->count() + 1;
                $invoice->control_number = '00-'.str_pad((string) $nextSeq, 8, '0', STR_PAD_LEFT);
            }

            if (empty($invoice->fiscal_machine_serial)) {
                $invoice->fiscal_machine_serial = $issuer['fiscal_machine_serial'];
            }

            if (empty($invoice->issuer_business_name)) {
                $invoice->issuer_business_name = $issuer['business_name'];
            }

            if (empty($invoice->issuer_rif)) {
                $invoice->issuer_rif = $issuer['rif'];
            }

            if (empty($invoice->issuer_address)) {
                $invoice->issuer_address = $issuer['address'];
            }

            if (empty($invoice->payment_condition)) {
                $invoice->payment_condition = self::CONDITION_CASH;
            }

            $customer = $invoice->customer_id ? Customer::find($invoice->customer_id) : ($invoice->order?->customer);

            if (empty($invoice->customer_name)) {
                $invoice->customer_name = $customer?->name ?? 'Consumidor Final';
            }

            if (empty($invoice->customer_identification)) {
                $invoice->customer_identification = $customer?->identification_number ?? 'V-00000000';
            }

            if (empty($invoice->customer_address)) {
                $invoice->customer_address = $customer?->address ?: 'Caracas, Distrito Capital';
            }

            if (empty($invoice->customer_phone)) {
                $invoice->customer_phone = $customer?->phone ?: 'N/A';
            }

            $fiscalData = is_array($invoice->fiscal_data) ? $invoice->fiscal_data : [];
            $itemsSummary = $fiscalData['items_tax_summary'] ?? [];

            if (empty($itemsSummary) && $invoice->order_id) {
                $order = Order::with('items.product')->find($invoice->order_id);
                if ($order && $order->items->isNotEmpty()) {
                    $itemsSummary = $order->items->map(function ($item) {
                        $rate = (float) ($item->tax_rate ?? $item->product?->tax_rate ?? 16.0);

                        return [
                            'product_id' => $item->product_id,
                            'sku' => $item->product?->sku ?? 'ITEM',
                            'name' => $item->product?->name ?? 'Producto',
                            'quantity' => (int) $item->quantity,
                            'unit_price' => (float) $item->unit_price,
                            'subtotal' => (float) $item->subtotal,
                            'tax_rate' => $rate,
                            'tax_code' => self::resolveTaxCode($rate),
                            'tax' => (float) ($item->tax ?? round($item->subtotal * ($rate / 100), 2)),
                        ];
                    })->toArray();
                }
            } else {
                $itemsSummary = array_map(function (array $item): array {
                    $rate = (float) ($item['tax_rate'] ?? 16.0);
                    $item['tax_code'] = $item['tax_code'] ?? self::resolveTaxCode($rate);
                    $item['sku'] = $item['sku'] ?? 'ITEM';

                    return $item;
                }, $itemsSummary);
            }

            $payments = $invoice->payment_breakdown['payments'] ?? null;
            $breakdown = self::computeTaxBreakdown(
                items: $itemsSummary,
                subtotal: (float) ($invoice->subtotal ?? 0),
                tax: (float) ($invoice->tax ?? 0),
                discount: (float) ($invoice->discount ?? 0),
                tip: (float) ($invoice->tip ?? 0),
                total: (float) ($invoice->total ?? 0),
                paymentMethod: (string) ($invoice->payment_method ?? self::METHOD_CASH),
                payments: is_array($payments) ? $payments : null
            );

            if (! isset($invoice->attributes['exempt_amount']) || (int) $invoice->attributes['exempt_amount'] === 0) {
                $invoice->exempt_amount = $breakdown['exempt_amount'];
            }

            if (! isset($invoice->attributes['taxable_base']) || (int) $invoice->attributes['taxable_base'] === 0) {
                $invoice->taxable_base = $breakdown['taxable_base_total'];
            }

            if (! isset($invoice->attributes['igtf_amount']) || (int) $invoice->attributes['igtf_amount'] === 0) {
                $invoice->igtf_amount = $breakdown['igtf_amount'];
            }

            $rates = app(ExchangeRateService::class)->getAllCurrentRates();
            $usdRate = (float) ($invoice->exchange_rate ?: ($rates['USD'] ?? 45.5));
            $eurRate = (float) ($rates['EUR'] ?? 49.5);
            $totalVes = (float) ($invoice->total ?? 0);

            if (empty($invoice->exchange_rate)) {
                $invoice->exchange_rate = $usdRate;
            }

            $invoice->fiscal_data = array_merge($fiscalData, [
                'document_type' => 'FACTURA',
                'seniat_providence' => $issuer['seniat_providence'],
                'control_number' => $invoice->control_number,
                'fiscal_machine_serial' => $invoice->fiscal_machine_serial,
                'payment_condition' => $invoice->payment_condition,
                'issuer' => [
                    'business_name' => $invoice->issuer_business_name,
                    'rif' => $invoice->issuer_rif,
                    'address' => $invoice->issuer_address,
                    'phone' => $issuer['phone'],
                ],
                'customer' => [
                    'name' => $invoice->customer_name,
                    'identification' => $invoice->customer_identification,
                    'address' => $invoice->customer_address,
                    'phone' => $invoice->customer_phone,
                ],
                'customer_name' => $invoice->customer_name,
                'customer_identification' => $invoice->customer_identification,
                'customer_address' => $invoice->customer_address,
                'customer_phone' => $invoice->customer_phone,
                'tax_breakdown' => $breakdown,
                'exchange_rates' => [
                    'USD' => $usdRate,
                    'EUR' => $eurRate,
                    'total_usd' => $usdRate > 0 ? round($totalVes / $usdRate, 2) : 0.0,
                    'total_eur' => $eurRate > 0 ? round($totalVes / $eurRate, 2) : 0.0,
                ],
                'items_tax_summary' => $itemsSummary,
            ]);
        });
    }

    /**
     * Resolve Venezuelan SENIAT tax code letter: (E) Exento, (R) Reducida 8%, (G) General 16%.
     */
    public static function resolveTaxCode(float $taxRate): string
    {
        if ($taxRate <= 0.0) {
            return 'E';
        }

        if ($taxRate <= 8.0) {
            return 'R';
        }

        return 'G';
    }

    /**
     * Compute full Venezuelan fiscal tax breakdown (SENIAT Providencia 0071, LIVA & IGTF).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>|null  $payments
     * @return array{
     *     exempt_amount: float,
     *     taxable_base_general: float,
     *     tax_rate_general: float,
     *     tax_amount_general: float,
     *     taxable_base_reduced: float,
     *     tax_rate_reduced: float,
     *     tax_amount_reduced: float,
     *     taxable_base_total: float,
     *     total_iva: float,
     *     discount: float,
     *     tip: float,
     *     igtf_rate: float,
     *     igtf_base: float,
     *     igtf_amount: float,
     *     grand_total_with_igtf: float
     * }
     */
    public static function computeTaxBreakdown(
        array $items,
        float $subtotal,
        float $tax,
        float $discount = 0.0,
        float $tip = 0.0,
        float $total = 0.0,
        string $paymentMethod = self::METHOD_CASH,
        ?array $payments = null
    ): array {
        $exemptAmount = 0.0;
        $taxableBaseGeneral = 0.0;
        $taxAmountGeneral = 0.0;
        $taxableBaseReduced = 0.0;
        $taxAmountReduced = 0.0;

        if (! empty($items)) {
            foreach ($items as $item) {
                $rate = (float) ($item['tax_rate'] ?? 16.0);
                $itemSub = (float) ($item['subtotal'] ?? ((float) ($item['unit_price'] ?? 0) * (int) ($item['quantity'] ?? 1)));
                $itemTax = isset($item['tax']) ? (float) $item['tax'] : round($itemSub * ($rate / 100), 2);
                $itemNetBase = max(0.0, round($itemSub - $itemTax, 2));

                if ($rate <= 0.0) {
                    $exemptAmount += $itemSub;
                } elseif ($rate <= 8.0) {
                    $taxableBaseReduced += $itemNetBase;
                    $taxAmountReduced += $itemTax;
                } else {
                    $taxableBaseGeneral += $itemNetBase;
                    $taxAmountGeneral += $itemTax;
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

        $exemptAmount = round($exemptAmount, 2);
        $taxableBaseGeneral = round($taxableBaseGeneral, 2);
        $taxAmountGeneral = round($taxAmountGeneral, 2);
        $taxableBaseReduced = round($taxableBaseReduced, 2);
        $taxAmountReduced = round($taxAmountReduced, 2);
        $taxableBaseTotal = round($taxableBaseGeneral + $taxableBaseReduced, 2);
        $subtotalWithoutTax = round($exemptAmount + $taxableBaseTotal, 2);

        // IGTF (3%) applies to foreign currency / crypto payments in Venezuela
        $foreignMethods = [self::METHOD_CASH_USD, self::METHOD_CASH_EUR, self::METHOD_BINANCE_PAY];
        $igtfBase = 0.0;

        if (in_array($paymentMethod, $foreignMethods, true)) {
            $igtfBase = $total;
        } elseif ($paymentMethod === self::METHOD_SPLIT && is_array($payments)) {
            foreach ($payments as $p) {
                if (in_array($p['method'] ?? '', $foreignMethods, true)) {
                    $igtfBase += (float) ($p['amount'] ?? 0);
                }
            }
        }

        $igtfBase = round($igtfBase, 2);
        $igtfAmount = round($igtfBase * 0.03, 2);

        return [
            'tax_included' => true,
            'exempt_amount' => $exemptAmount,
            'taxable_base_general' => $taxableBaseGeneral,
            'tax_rate_general' => 16.0,
            'tax_amount_general' => $taxAmountGeneral,
            'taxable_base_reduced' => $taxableBaseReduced,
            'tax_rate_reduced' => 8.0,
            'tax_amount_reduced' => $taxAmountReduced,
            'taxable_base_total' => $taxableBaseTotal,
            'subtotal_without_tax' => $subtotalWithoutTax,
            'total_iva' => round($tax, 2),
            'discount' => round($discount, 2),
            'tip' => round($tip, 2),
            'igtf_rate' => 3.0,
            'igtf_base' => $igtfBase,
            'igtf_amount' => $igtfAmount,
            'grand_total_with_igtf' => round($total + $igtfAmount, 2),
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<CashShift, $this>
     */
    public function cashShift(): BelongsTo
    {
        return $this->belongsTo(CashShift::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
