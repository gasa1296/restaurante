<?php

namespace App\Models;

use App\Casts\ScaledIntegerCast;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $currency
 * @property float $rate
 * @property string $source
 * @property Carbon $fetched_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'currency',
    'rate',
    'source',
    'fetched_at',
])]
class ExchangeRate extends Model
{
    public const CURRENCY_USD = 'USD';

    public const CURRENCY_EUR = 'EUR';

    public const CURRENCY_VES = 'VES';

    protected function casts(): array
    {
        return [
            'rate' => ScaledIntegerCast::class,
            'fetched_at' => 'datetime',
        ];
    }
}
