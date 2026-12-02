<?php

namespace App\Models;

use App\Casts\CentIntegerCast;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property float $initial_amount
 * @property float $expected_cash
 * @property float|null $actual_cash
 * @property float|null $difference
 * @property string $status
 * @property Carbon $opened_at
 * @property Carbon|null $closed_at
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $user
 */
#[Fillable([
    'user_id',
    'initial_amount',
    'expected_cash',
    'actual_cash',
    'difference',
    'status',
    'opened_at',
    'closed_at',
    'notes',
])]
class CashShift extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'initial_amount' => CentIntegerCast::class,
            'expected_cash' => CentIntegerCast::class,
            'actual_cash' => CentIntegerCast::class,
            'difference' => CentIntegerCast::class,
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<CashMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    public function getCashSalesTotal(): float
    {
        $directCash = round(((float) $this->invoices()
            ->whereIn('payment_method', ['cash', 'cash_usd', 'cash_eur'])
            ->sum('received_amount')) / 100, 2);

        $splitCash = 0.0;
        $splitInvoices = $this->invoices()->where('payment_method', Invoice::METHOD_SPLIT)->get();
        foreach ($splitInvoices as $inv) {
            foreach ($inv->payment_breakdown['payments'] ?? [] as $sub) {
                if (in_array($sub['method'] ?? '', ['cash', 'cash_usd', 'cash_eur'], true)) {
                    $splitCash += (float) ($sub['received_amount'] ?? $sub['amount'] ?? 0);
                }
            }
        }

        return round($directCash + $splitCash, 2);
    }

    public function getManualInTotal(): float
    {
        return round(((float) $this->movements()
            ->where('type', CashMovement::TYPE_IN)
            ->sum('amount')) / 100, 2);
    }

    public function getManualOutTotal(): float
    {
        return round(((float) $this->movements()
            ->where('type', CashMovement::TYPE_OUT)
            ->sum('amount')) / 100, 2);
    }

    public function calculateExpectedCash(): float
    {
        // Initial cash + Cash Sales (less change given) + Manual In - Manual Out
        $cashSalesDirect = round(((float) $this->invoices()
            ->where('payment_method', 'cash')
            ->sum('total')) / 100, 2);

        $splitCash = 0.0;
        $splitInvoices = $this->invoices()->where('payment_method', Invoice::METHOD_SPLIT)->get();
        foreach ($splitInvoices as $inv) {
            foreach ($inv->payment_breakdown['payments'] ?? [] as $sub) {
                if (($sub['method'] ?? '') === 'cash') {
                    $splitCash += (float) ($sub['amount'] ?? 0);
                }
            }
        }

        $cashSales = round($cashSalesDirect + $splitCash, 2);

        return round($this->initial_amount + $cashSales + $this->getManualInTotal() - $this->getManualOutTotal(), 2);
    }

    /**
     * @param  Builder<CashShift>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', self::STATUS_OPEN);
    }
}
