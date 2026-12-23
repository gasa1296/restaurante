<?php

namespace App\Http\Requests\Pos;

use App\Services\Billing\PaymentGatewayRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChargeOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && $user->can('pos.charge-order');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(PaymentGatewayRegistry $gatewayRegistry): array
    {
        $allowedMethods = array_keys($gatewayRegistry->all());

        return [
            'payment_method' => ['required', 'string', Rule::in($allowedMethods)],
            'received_amount' => ['nullable', 'numeric', 'min:0'],
            'received_usd' => ['nullable', 'numeric', 'min:0'],
            'received_eur' => ['nullable', 'numeric', 'min:0'],
            'tip' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'last4' => ['nullable', 'string', 'max:10'],
            'bank' => ['nullable', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:120'],
            'operation_id' => ['nullable', 'string', 'max:120'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_identification' => ['nullable', 'string', 'max:50'],
            'customer_address' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'payments' => ['nullable', 'array'],
            'payments.*.method' => ['required_with:payments', 'string', Rule::in($allowedMethods)],
            'payments.*.amount' => ['required_with:payments', 'numeric', 'min:0.01'],
            'payments.*.received_amount' => ['nullable', 'numeric', 'min:0'],
            'payments.*.received_usd' => ['nullable', 'numeric', 'min:0'],
            'payments.*.received_eur' => ['nullable', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:120'],
            'payments.*.operation_id' => ['nullable', 'string', 'max:120'],
            'payments.*.last4' => ['nullable', 'string', 'max:10'],
            'payments.*.bank' => ['nullable', 'string', 'max:120'],
        ];
    }
}
