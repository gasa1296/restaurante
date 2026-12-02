<?php

namespace App\Services\Billing\Strategies;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Models\Order;
use InvalidArgumentException;

class PagoMovilPaymentStrategy implements PaymentGatewayStrategyInterface
{
    public function getKey(): string
    {
        return 'pago_movil';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{success: bool, transaction_id: string|null, message: string|null, change: float, reference: string}
     */
    public function process(Order $order, float $amount, array $payload = []): array
    {
        $reference = trim((string) ($payload['reference'] ?? $payload['operation_id'] ?? ''));

        if (empty($reference)) {
            throw new InvalidArgumentException('El ID de Operación / Referencia Bancaria es obligatorio para pagos con Pago Móvil.');
        }

        return [
            'success' => true,
            'transaction_id' => "PM-{$reference}",
            'reference' => $reference,
            'message' => "Pago Móvil validado exitosamente con referencia [{$reference}].",
            'change' => 0.0,
        ];
    }
}
