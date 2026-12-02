<?php

namespace App\Models;

use App\Casts\CentIntegerCast;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $cash_shift_id
 * @property int $user_id
 * @property string $type
 * @property float $amount
 * @property string $reason
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read CashShift $cashShift
 * @property-read User $user
 */
#[Fillable([
    'cash_shift_id',
    'user_id',
    'type',
    'amount',
    'reason',
    'notes',
])]
class CashMovement extends Model
{
    public const TYPE_IN = 'in';

    public const TYPE_OUT = 'out';

    protected function casts(): array
    {
        return [
            'cash_shift_id' => 'integer',
            'user_id' => 'integer',
            'amount' => CentIntegerCast::class,
        ];

    }

    /**
     * @return BelongsTo<CashShift, $this>
     */
    public function cashShift(): BelongsTo
    {
        return $this->belongsTo(CashShift::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
