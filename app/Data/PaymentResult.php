<?php

namespace App\Data;

readonly class PaymentResult
{
    /**
     * @param  array<int, array<string, mixed>>|null  $payments
     */
    public function __construct(
        public bool $success,
        public ?string $transactionId = null,
        public ?string $message = null,
        public float $change = 0.0,
        public float $receivedAmount = 0.0,
        public ?string $reference = null,
        public string $currency = 'VES',
        public ?float $exchangeRate = null,
        public ?array $payments = null,
        public ?float $changeForeign = null,
    ) {}
}
