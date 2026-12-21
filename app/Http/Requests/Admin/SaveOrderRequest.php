<?php

namespace App\Http\Requests\Admin;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        /** @var Order|null $order */
        $order = $this->route('order');
        if ($order !== null) {
            return $user->can('update', $order);
        }

        return $user->can('create', Order::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'dining_table_id' => ['nullable', 'integer', 'exists:dining_tables,id'],
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'type' => [
                'required',
                Rule::in([Order::TYPE_DINE_IN, Order::TYPE_TAKEAWAY, Order::TYPE_DELIVERY]),
            ],
            'status' => [
                'required',
                Rule::in([
                    Order::STATUS_ACTIVE,
                    Order::STATUS_BILLED,
                    Order::STATUS_PAID,
                    Order::STATUS_CANCELLED,
                ]),
            ],
            'diners_count' => ['required', 'integer', 'min:1'],
            'closed_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
