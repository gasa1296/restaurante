<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $area_id
 * @property string $identifier
 * @property int $capacity
 * @property string $status
 * @property int $position_x
 * @property int $position_y
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Area|null $area
 * @property-read Collection<int, Order> $orders
 * @property-read Collection<int, Order> $activeOrders
 */
#[Fillable(['area_id', 'identifier', 'capacity', 'status', 'position_x', 'position_y'])]
class DiningTable extends Model
{
    public const STATUS_AVAILABLE = 'available';

    public const STATUS_OCCUPIED = 'occupied';

    public const STATUS_BILLED = 'billed';

    public const STATUS_DIRTY = 'dirty';

    public const STATUS_RESERVED = 'reserved';

    protected function casts(): array
    {
        return [
            'area_id' => 'integer',
            'capacity' => 'integer',
            'position_x' => 'integer',
            'position_y' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Active or billed orders currently assigned to this table.
     *
     * @return HasMany<Order, $this>
     */
    public function activeOrders(): HasMany
    {
        return $this->hasMany(Order::class)
            ->whereIn('status', [Order::STATUS_ACTIVE, Order::STATUS_BILLED])
            ->latest('id');
    }

    /**
     * @param  Builder<DiningTable>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('status', self::STATUS_AVAILABLE);
    }

    /**
     * @param  Builder<DiningTable>  $query
     */
    public function scopeOccupied(Builder $query): void
    {
        $query->where('status', self::STATUS_OCCUPIED);
    }
}
