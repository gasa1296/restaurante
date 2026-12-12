<?php

namespace App\Services\Billing\Strategies;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Data\PaymentResult;
use App\Models\Order;
use InvalidArgumentException;

abstract class AbstractReferencePaymentStrategy implements PaymentGatewayStrategyInterface
{
    abstract protected function getTransactionPrefix(): string;

    abstract protected function getMissingReferenceMessage(): string;

    abstract protected function getSuccessMessage(string $reference): string;

    public function requiresReference(): bool
    {
        return true;
    }

    public function isForeignCurrency(): bool
    {
        return false;
    }

    public function affectsLocalCashDrawer(): bool
    {
        return false;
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
        $reference = trim((string) ($payload['reference'] ?? $payload['operation_id'] ?? $payload['auth_code'] ?? ''));

        if ($reference === '') {
            throw new InvalidArgumentException($this->getMissingReferenceMessage());
        }

        return new PaymentResult(
            success: true,
            transactionId: $this->buildTransactionId($reference, $payload),
            message: $this->getSuccessMessage($reference),
            change: 0.0,
            receivedAmount: round($amount, 2),
            reference: $reference,
            currency: $this->getCurrency(),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function buildTransactionId(string $reference, array $payload): string
    {
        return $this->getTransactionPrefix().'-'.$reference;
    }
}
