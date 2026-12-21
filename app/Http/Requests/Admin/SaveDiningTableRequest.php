<?php

namespace App\Http\Requests\Admin;

use App\Models\DiningTable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveDiningTableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('catalog.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'area_id' => ['required', 'integer', 'exists:areas,id'],
            'identifier' => ['required', 'string', 'max:100'],
            'capacity' => ['required', 'integer', 'min:1'],
            'status' => [
                'required',
                Rule::in([
                    DiningTable::STATUS_AVAILABLE,
                    DiningTable::STATUS_OCCUPIED,
                    DiningTable::STATUS_BILLED,
                    DiningTable::STATUS_DIRTY,
                    DiningTable::STATUS_RESERVED,
                ]),
            ],
            'position_x' => ['required', 'integer'],
            'position_y' => ['required', 'integer'],
        ];
    }
}
