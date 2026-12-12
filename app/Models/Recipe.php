<?php

namespace App\Models;

use App\Casts\ScaledIntegerCast;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $product_id
 * @property string $ingredient_type
 * @property int $ingredient_id
 * @property float $quantity
 * @property float $yield_factor
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Product|null $product
 * @property-read Model|null $ingredient
 */
#[Fillable(['product_id', 'ingredient_type', 'ingredient_id', 'quantity', 'yield_factor'])]
class Recipe extends Model
{
    protected $attributes = [
        'yield_factor' => 10000,
    ];

    protected static function booted(): void
    {
        static::saving(function (Recipe $recipe): void {
            if (! empty($recipe->ingredient_id) && empty($recipe->ingredient_type)) {
                $ingredient = Product::find($recipe->ingredient_id);
                $recipe->ingredient_type = ($ingredient && $ingredient->inventory_type === Product::TYPE_RAW_MATERIAL)
                    ? 'raw_material'
                    : 'product';
            }
        });
    }

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'ingredient_id' => 'integer',
            'quantity' => ScaledIntegerCast::class,
            'yield_factor' => ScaledIntegerCast::class,
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function ingredient(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'ingredient_type', 'ingredient_id');
    }
}
