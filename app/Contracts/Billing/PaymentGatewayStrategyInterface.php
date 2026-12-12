<?php

namespace App\Contracts\Billing;

use App\Data\PaymentResult;
use App\Models\Order;

interface PaymentGatewayStrategyInterface
{
    public function getKey(): string;

    public function getLabel(): string;

    public function requiresReference(): bool;

    public function isForeignCurrency(): bool;

    public function affectsLocalCashDrawer(): bool;

    public function getCurrency(): string;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function process(Order $order, float $amount, array $payload = []): PaymentResult;
}
