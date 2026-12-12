<?php

namespace App\Services\Billing\Strategies;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Data\PaymentResult;
use App\Models\Order;
use App\Services\Currency\ExchangeRateService;
use InvalidArgumentException;

abstract class AbstractForeignCashStrategy implements PaymentGatewayStrategyInterface
{
    public function __construct(
        protected ExchangeRateService $currencyService
    ) {}

    abstract protected function getReceivedPayloadKey(): string;

    public function requiresReference(): bool
    {
        return false;
    }

    public function isForeignCurrency(): bool
    {
        return true;
    }

    public function affectsLocalCashDrawer(): bool
    {
        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function process(Order $order, float $amount, array $payload = []): PaymentResult
    {
        $currency = $this->getCurrency();
        $rate = $this->currencyService->getRate($currency);

        if ($rate <= 0.0) {
            throw new InvalidArgumentException("La tasa de cambio para {$currency} no es válida ({$rate}).");
        }

        $neededForeign = round($amount / $rate, 2);
        $receivedKey = $this->getReceivedPayloadKey();

        $receivedForeign = isset($payload[$receivedKey]) && $payload[$receivedKey] !== ''
            ? (float) $payload[$receivedKey]
            : (isset($payload['received_amount']) && $payload['received_amount'] !== ''
                ? round((float) $payload['received_amount'] / $rate, 2)
                : $neededForeign);

        if ($receivedForeign < $neededForeign) {
            throw new InvalidArgumentException("El monto recibido en {$currency} ({$receivedForeign}) es menor al total requerido en {$currency} ({$neededForeign} a tasa {$rate} VES/{$currency}).");
        }

        $changeForeign = round($receivedForeign - $neededForeign, 2);
        $changeVes = round($changeForeign * $rate, 2);

        return new PaymentResult(
            success: true,
            transactionId: 'CASH-'.$currency.'-'.strtoupper(bin2hex(random_bytes(4))),
            message: "Pago en efectivo {$currency} recibido exitosamente (Tasa: {$rate} VES/{$currency}).",
            change: $changeVes,
            receivedAmount: round($receivedForeign, 2),
            currency: $currency,
            exchangeRate: $rate,
            changeForeign: $changeForeign,
        );
    }
}
