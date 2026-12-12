<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * High-precision 4-decimal scaled integer cast (* 10000) for inventory quantities,
 * recipe BOM amounts, yield factors, weighted average costs, and BCV exchange rates.
 *
 * @implements CastsAttributes<?float, float|int|string|null>
 */
class ScaledIntegerCast implements CastsAttributes
{
    public const SCALE = 10000;

    public const PRECISION = 4;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?float
    {
        if ($value === null) {
            return null;
        }

        return round(((float) $value) / self::SCALE, self::PRECISION);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }

        return (int) round(((float) $value) * self::SCALE);
    }
}
