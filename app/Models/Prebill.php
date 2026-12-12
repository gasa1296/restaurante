<?php

namespace App\Models;

use App\Casts\CentIntegerCast;
use App\Casts\ScaledIntegerCast;
use App\Services\Billing\FiscalDocumentService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property int $order_id
 * @property int|null $user_id
 * @property int|null $customer_id
 * @property string|null $customer_name
 * @property string|null $customer_identification
 * @property string|null $customer_address
 * @property string|null $customer_phone
 * @property string|null $issuer_business_name
 * @property string|null $issuer_rif
 * @property string|null $issuer_address
 * @property float $exempt_amount
 * @property float $taxable_base
 * @property float $subtotal
 * @property float $discount
 * @property float $tax
 * @property float $tip
 * @property float $igtf_amount
 * @property float $total
 * @property float|null $exchange_rate
 * @property int $items_count
 * @property string|null $notes
 * @property array<int, array<string, mixed>>|null $snapshot
 * @property array<string, mixed>|null $fiscal_data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Order|null $order
 * @property-read User|null $user
 * @property-read Customer|null $customer
 */
#[Fillable([
    'code',
    'order_id',
    'user_id',
    'customer_id',
    'customer_name',
    'customer_identification',
    'customer_address',
    'customer_phone',
    'issuer_business_name',
    'issuer_rif',
    'issuer_address',
    'exempt_amount',
    'taxable_base',
    'subtotal',
    'discount',
    'tax',
    'tip',
    'igtf_amount',
    'total',
    'exchange_rate',
    'items_count',
    'notes',
    'snapshot',
    'fiscal_data',
])]
class Prebill extends Model
{
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'user_id' => 'integer',
            'customer_id' => 'integer',
            'exempt_amount' => CentIntegerCast::class,
            'taxable_base' => CentIntegerCast::class,
            'subtotal' => CentIntegerCast::class,
            'discount' => CentIntegerCast::class,
            'tax' => CentIntegerCast::class,
            'tip' => CentIntegerCast::class,
            'igtf_amount' => CentIntegerCast::class,
            'total' => CentIntegerCast::class,
            'exchange_rate' => ScaledIntegerCast::class,
            'items_count' => 'integer',
            'snapshot' => 'array',
            'fiscal_data' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Prebill $prebill): void {
            app(FiscalDocumentService::class)->enrichPrebill($prebill);
        });
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
