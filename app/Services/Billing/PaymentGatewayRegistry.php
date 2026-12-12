<?php

namespace App\Services\Billing;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use InvalidArgumentException;

class PaymentGatewayRegistry
{
    /**
     * @var array<string, PaymentGatewayStrategyInterface>
     */
    protected array $strategies = [];

    /**
     * @param  iterable<PaymentGatewayStrategyInterface>  $strategies
     */
    public function __construct(iterable $strategies = [])
    {
        foreach ($strategies as $strategy) {
            $this->register($strategy);
        }
    }

    public function register(PaymentGatewayStrategyInterface $strategy): void
    {
        $this->strategies[$strategy->getKey()] = $strategy;
    }

    public function has(string $key): bool
    {
        return isset($this->strategies[$key]);
    }

    public function get(string $key): PaymentGatewayStrategyInterface
    {
        if (! isset($this->strategies[$key])) {
            throw new InvalidArgumentException("Método de pago [{$key}] no está registrado.");
        }

        return $this->strategies[$key];
    }

    /**
     * @return array<string, PaymentGatewayStrategyInterface>
     */
    public function all(): array
    {
        return $this->strategies;
    }
}
