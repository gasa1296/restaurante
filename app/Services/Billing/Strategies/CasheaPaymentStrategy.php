<?php

namespace App\Services\Billing\Strategies;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Models\Order;
use InvalidArgumentException;

class CasheaPaymentStrategy implements PaymentGatewayStrategyInterface
{
    public function getKey(): string
    {
        return 'cashea';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{success: bool, transaction_id: string|null, message: string|null, change: float, reference: string}
     */
    public function process(Order $order, float $amount, array $payload = []): array
    {
        $reference = trim((string) ($payload['reference'] ?? $payload['operation_id'] ?? ''));

        if (empty($reference)) {
            throw new InvalidArgumentException('El ID de Operación / Folio de Referencia es obligatorio para pagos con Cashea.');
        }

        return [
            'success' => true,
            'transaction_id' => "CASHEA-{$reference}",
            'reference' => $reference,
            'message' => "Financiamiento por cuotas Cashea procesado con folio [{$reference}].",
            'change' => 0.0,
        ];
    }
}
