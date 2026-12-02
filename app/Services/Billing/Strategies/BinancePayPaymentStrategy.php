<?php

namespace App\Services\Billing\Strategies;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Models\Order;
use InvalidArgumentException;

class BinancePayPaymentStrategy implements PaymentGatewayStrategyInterface
{
    public function getKey(): string
    {
        return 'binance_pay';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{success: bool, transaction_id: string|null, message: string|null, change: float, reference: string}
     */
    public function process(Order $order, float $amount, array $payload = []): array
    {
        $reference = trim((string) ($payload['reference'] ?? $payload['operation_id'] ?? ''));

        if (empty($reference)) {
            throw new InvalidArgumentException('El ID de Orden / Transacción Binance Pay (TXID) es obligatorio.');
        }

        return [
            'success' => true,
            'transaction_id' => "BINANCE-{$reference}",
            'reference' => $reference,
            'message' => "Pago en criptomoneda / USDT procesado mediante Binance Pay con TXID [{$reference}].",
            'change' => 0.0,
        ];
    }
}
