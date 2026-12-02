<?php

namespace App\Services\Billing\Strategies;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Models\Order;

class TransferPaymentStrategy implements PaymentGatewayStrategyInterface
{
    public function getKey(): string
    {
        return 'transfer';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{success: bool, transaction_id: string|null, message: string|null, change: float}
     */
    public function process(Order $order, float $amount, array $payload = []): array
    {
        $reference = trim((string) ($payload['reference'] ?? $payload['operation_id'] ?? ''));

        if (empty($reference)) {
            throw new \InvalidArgumentException('El ID de Operación / Folio de Referencia es obligatorio para transferencias bancarias.');
        }

        return [
            'success' => true,
            'transaction_id' => "TRF-{$reference}",
            'reference' => $reference,
            'message' => 'Transferencia bancaria validada correctamente.',
            'change' => 0.0,
        ];
    }
}
