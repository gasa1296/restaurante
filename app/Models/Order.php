<?php

namespace App\Models;

use App\Casts\CentIntegerCast;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $dining_table_id
 * @property int $user_id
 * @property int|null $customer_id
 * @property int|null $cash_shift_id
 * @property string $code
 * @property string $type
 * @property string $status
 * @property int $diners_count
 * @property float $subtotal
 * @property float $tax
 * @property float $discount
 * @property float $tip
 * @property float $total
 * @property string|null $notes
 * @property Carbon $opened_at
 * @property Carbon|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read DiningTable|null $diningTable
 * @property-read User|null $user
 * @property-read Customer|null $customer
 * @property-read CashShift|null $cashShift
 * @property-read Invoice|null $invoice
 */
#[Fillable([
    'dining_table_id',
    'user_id',
    'customer_id',
    'cash_shift_id',
    'code',
    'type',
    'status',
    'diners_count',
    'subtotal',
    'tax',
    'discount',
    'tip',
    'total',
    'notes',
    'opened_at',
    'closed_at',
])]
class Order extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_BILLED = 'billed';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    public const TYPE_DINE_IN = 'dine_in';

    public const TYPE_TAKEAWAY = 'takeaway';

    public const TYPE_DELIVERY = 'delivery';

    protected function casts(): array
    {
        return [
            'dining_table_id' => 'integer',
            'user_id' => 'integer',
            'customer_id' => 'integer',
            'cash_shift_id' => 'integer',
            'diners_count' => 'integer',
            'subtotal' => CentIntegerCast::class,
            'tax' => CentIntegerCast::class,
            'discount' => CentIntegerCast::class,
            'tip' => CentIntegerCast::class,
            'total' => CentIntegerCast::class,
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];

    }

    /**
     * @return BelongsTo<DiningTable, $this>
     */
    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class);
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

    /**
     * @return BelongsTo<CashShift, $this>
     */
    public function cashShift(): BelongsTo
    {
        return $this->belongsTo(CashShift::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /**
     * @return HasMany<Prebill, $this>
     */
    public function prebills(): HasMany
    {
        return $this->hasMany(Prebill::class);
    }

    /**
     * @param  Builder<Order>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', self::STATUS_ACTIVE);
    }
}
