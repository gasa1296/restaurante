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

        static::addGlobalScope('raw_material', function (Builder $builder) {
            $builder->where('inventory_type', self::TYPE_RAW_MATERIAL);
        });

        static::creating(function (Product $model) {
            $model->inventory_type = self::TYPE_RAW_MATERIAL;
            if (empty($model->sku) && ! empty($model->code)) {
                $model->sku = $model->code;
            } elseif (empty($model->code) && ! empty($model->sku)) {
                $model->code = $model->sku;
            }
            if (empty($model->station)) {
                $model->station = self::STATION_KITCHEN;
            }
            if (empty($model->price)) {
                $model->price = 0;
            }
            if (! isset($model->attributes['cost']) && isset($model->attributes['average_cost'])) {
                $model->cost = $model->average_cost;
            }
            if (! isset($model->attributes['average_cost']) && isset($model->attributes['cost'])) {
                $model->average_cost = $model->cost;
            }
        });

        static::saving(function (Product $model) {
            $model->inventory_type = self::TYPE_RAW_MATERIAL;
            if (empty($model->sku) && ! empty($model->code)) {
                $model->sku = $model->code;
            } elseif (empty($model->code) && ! empty($model->sku)) {
                $model->code = $model->sku;
            }
            if (empty($model->station)) {
                $model->station = self::STATION_KITCHEN;
            }
            if (empty($model->price)) {
                $model->price = 0;
            }
        });
    }
}
