<?php

namespace App\Services\Billing\Strategies;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Models\Order;

class CardPaymentStrategy implements PaymentGatewayStrategyInterface
{
    public function getKey(): string
    {
        return 'card';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{success: bool, transaction_id: string|null, message: string|null, change: float}
     */
    public function process(Order $order, float $amount, array $payload = []): array
    {
        $reference = trim((string) ($payload['reference'] ?? $payload['operation_id'] ?? $payload['auth_code'] ?? ''));

        if (empty($reference)) {
            throw new \InvalidArgumentException('El ID de Operación / Folio de Autorización es obligatorio para cobros con tarjeta.');
        }

        $last4 = $payload['last4'] ?? '0000';

        return [
            'success' => true,
            'transaction_id' => "CARD-{$last4}-AUTH-{$reference}",
            'reference' => $reference,
            'message' => 'Cobro con tarjeta autorizado exitosamente.',
            'change' => 0.0,
        ];
    }
}
