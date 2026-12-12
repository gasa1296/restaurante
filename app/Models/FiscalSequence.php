<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $series
 * @property int $last_number
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['series', 'last_number'])]
class FiscalSequence extends Model
{
    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
        ];
    }
}
