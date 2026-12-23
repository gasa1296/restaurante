<?php

namespace App\Models;

use App\Casts\CentIntegerCast;
use App\Casts\ScaledIntegerCast;
use App\Services\Billing\FiscalDocumentService;
use App\Services\Billing\TaxCalculationService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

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
 * @property int $print_count
 * @property Carbon|null $first_printed_at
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
    'print_count',
    'first_printed_at',
])]
class Invoice extends Model
{
    public const SENIAT_ID_REGEX = '/^([VEJGPC]-\d{6,9}(-\d)?|P-[A-Z0-9]{5,15})$/i';

    public const SENIAT_RIF_REGEX = '/^[VEJGPC]-\d{8}-\d$/i';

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
            'exchange_rate' => ScaledIntegerCast::class,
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
            'print_count' => 'integer',
            'first_printed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Invoice $invoice): void {
            app(FiscalDocumentService::class)->enrichInvoice($invoice);
        });

        static::updating(function (Invoice $invoice): void {
            $allowed = ['print_count', 'first_printed_at', 'updated_at'];
            $dirty = array_keys($invoice->getDirty());
            $disallowed = array_diff($dirty, $allowed);

            if ($disallowed !== []) {
                throw new LogicException('Las facturas fiscales emitidas son inmutables conforme a la normativa del SENIAT.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Las facturas fiscales emitidas no pueden ser eliminadas conforme a la normativa del SENIAT.');
        });
    }

    /**
     * Resolve Venezuelan SENIAT tax code letter: (E) Exento, (R) Reducida 8%, (G) General 16%.
     */
    public static function resolveTaxCode(float $taxRate): string
    {
        return app(TaxCalculationService::class)->resolveTaxCode($taxRate);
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
    public static function computeTaxBreakdown(
        array $items,
        float $subtotal,
        float $tax,
        float $discount = 0.0,
        float $tip = 0.0,
        float $total = 0.0,
        string $paymentMethod = self::METHOD_CASH,
        ?array $payments = null,
        bool $applyIgtf = true
    ): array {
        return app(TaxCalculationService::class)->computeTaxBreakdown(
            items: $items,
            subtotal: $subtotal,
            tax: $tax,
            discount: $discount,
            tip: $tip,
            total: $total,
            paymentMethod: $paymentMethod,
            payments: $payments,
            applyIgtf: $applyIgtf
        );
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
