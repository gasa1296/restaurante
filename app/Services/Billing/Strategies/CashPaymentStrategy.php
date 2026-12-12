<?php

namespace App\Services\Billing\Strategies;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Data\PaymentResult;
use App\Models\Invoice;
use App\Models\Order;
use InvalidArgumentException;

class CashPaymentStrategy implements PaymentGatewayStrategyInterface
{
    public function getKey(): string
    {
        return Invoice::METHOD_CASH;
    }

    public function getLabel(): string
    {
        return 'Efectivo (Bolívares)';
    }

    public function requiresReference(): bool
    {
        return false;
    }

    public function isForeignCurrency(): bool
    {
        return false;
    }

    public function affectsLocalCashDrawer(): bool
    {
        return true;
    }

    public function getCurrency(): string
    {
        return 'VES';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function process(Order $order, float $amount, array $payload = []): PaymentResult
    {
        $received = isset($payload['received_amount']) && $payload['received_amount'] !== ''
            ? (float) $payload['received_amount']
            : $amount;

        if ($received < $amount) {
            throw new InvalidArgumentException("El monto recibido ({$received}) es menor al total a cobrar ({$amount}).");
        }

        $change = round($received - $amount, 2);

        return new PaymentResult(
            success: true,
            transactionId: 'CASH-'.strtoupper(bin2hex(random_bytes(4))),
            message: 'Pago en efectivo recibido exitosamente.',
            change: $change,
            receivedAmount: round($received, 2),
            currency: 'VES',
        );
    }
}
