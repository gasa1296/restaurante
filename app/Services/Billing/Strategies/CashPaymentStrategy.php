<?php

namespace App\Services\Billing\Strategies;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Models\Order;
use InvalidArgumentException;

class CashPaymentStrategy implements PaymentGatewayStrategyInterface
{
    public function getKey(): string
    {
        return 'cash';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{success: bool, transaction_id: string|null, message: string|null, change: float}
     */
    public function process(Order $order, float $amount, array $payload = []): array
    {
        $received = (float) ($payload['received_amount'] ?? $amount);

        if ($received < $amount) {
            throw new InvalidArgumentException("El monto recibido ($received) es menor al total a cobrar ($amount).");
        }

        $change = round($received - $amount, 2);

        return [
            'success' => true,
            'transaction_id' => 'CASH-'.strtoupper(bin2hex(random_bytes(4))),
            'message' => 'Pago en efectivo recibido exitosamente.',
            'change' => $change,
        ];
    }
}
