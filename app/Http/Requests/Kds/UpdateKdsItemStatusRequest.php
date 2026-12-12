<?php

namespace App\Http\Requests\Kds;

use App\Models\OrderItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateKdsItemStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && $user->can('kds.update-status');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => [
                'required',
                'string',
                Rule::in([
                    OrderItem::STATUS_PENDING,
                    OrderItem::STATUS_IN_PREPARATION,
                    OrderItem::STATUS_READY,
                    OrderItem::STATUS_DELIVERED,
                ]),
            ],
        ];
    }
}
