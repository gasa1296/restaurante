<?php

namespace App\Contracts\Billing;

use App\Models\Order;

interface PaymentGatewayStrategyInterface
{
    public function getKey(): string;

    /**
     * @param  array<string, mixed>  $payload
     * @return array{success: bool, transaction_id: string|null, message: string|null}
     */
    public function process(Order $order, float $amount, array $payload = []): array;
}
