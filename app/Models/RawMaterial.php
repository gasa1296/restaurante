<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

/**
 * Compatibility model representing raw material items in the unified products table.
 */
class RawMaterial extends Product
{
    protected $table = 'products';

    protected $attributes = [
        'inventory_type' => self::TYPE_RAW_MATERIAL,
        'station' => self::STATION_KITCHEN,
        'price' => 0,
    ];

    protected static function booted(): void
    {
        parent::booted();

        static::addGlobalScope('raw_material', function (Builder $builder): void {
            $builder->where('inventory_type', self::TYPE_RAW_MATERIAL);
        });

        static::saving(function (Product $model): void {
            $model->inventory_type = self::TYPE_RAW_MATERIAL;

            if (empty($model->station)) {
                $model->station = self::STATION_KITCHEN;
            }

            if (empty($model->price)) {
                $model->price = 0;
            }
        });
    }
}
