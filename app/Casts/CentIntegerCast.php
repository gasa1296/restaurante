<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * @implements CastsAttributes<?float, float|int|string|null>
 */
class CentIntegerCast implements CastsAttributes
{
    /**
     * Cast the given value from database storage (integer multiplied by 100)
     * to a 2-digit decimal float (divided by 100).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?float
    {
        if ($value === null) {
            return null;
        }

        return round(((float) $value) / 100, 2);
    }

    /**
     * Prepare the given value for database storage (stored as integer multiplied by 100).
     *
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

        return (int) round(((float) $value) * 100);
    }
}
