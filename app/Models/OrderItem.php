<?php

namespace App\Models;

use App\Casts\CentIntegerCast;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property int $product_id
 * @property int $quantity
 * @property float $unit_price
 * @property float|null $tax_rate
 * @property float $subtotal
 * @property float|null $tax
 * @property array<string, mixed>|null $modifiers
 * @property string $station
 * @property string $kds_status
 * @property Carbon|null $sent_to_kds_at
 * @property Carbon|null $started_at
 * @property Carbon|null $ready_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Order|null $order
 * @property-read Product|null $product
 */
#[Fillable([
    'order_id',
    'product_id',
    'quantity',
    'unit_price',
    'tax_rate',
    'subtotal',
    'tax',
    'modifiers',
    'station',
    'kds_status',
    'sent_to_kds_at',
    'started_at',
    'ready_at',
    'delivered_at',
])]
class OrderItem extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PREPARATION = 'in_preparation';

    public const STATUS_READY = 'ready';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'product_id' => 'integer',
            'quantity' => 'integer',
            'unit_price' => CentIntegerCast::class,
            'tax_rate' => CentIntegerCast::class,
            'subtotal' => CentIntegerCast::class,
            'tax' => CentIntegerCast::class,
            'modifiers' => 'array',
            'sent_to_kds_at' => 'datetime',
            'started_at' => 'datetime',
            'ready_at' => 'datetime',
            'delivered_at' => 'datetime',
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
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
