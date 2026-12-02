<?php

namespace App\Services\Billing\Strategies;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Models\Order;
use App\Services\Currency\ExchangeRateService;
use InvalidArgumentException;

class CashUsdPaymentStrategy implements PaymentGatewayStrategyInterface
{
    public function __construct(
        protected ?ExchangeRateService $currencyService = null
    ) {
        $this->currencyService = $currencyService ?? app(ExchangeRateService::class);
    }

    public function getKey(): string
    {
        return 'cash_usd';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{success: bool, transaction_id: string|null, message: string|null, change: float, exchange_rate: float, currency: string}
     */
    public function process(Order $order, float $amount, array $payload = []): array
    {
        $rate = $this->currencyService->getRate('USD');

        // $amount is in base currency (VES).
        // Total needed in USD
        $neededUsd = round($amount / $rate, 2);

        // Received can be specified in USD or in VES
        $receivedUsd = isset($payload['received_usd'])
            ? (float) $payload['received_usd']
            : (isset($payload['received_amount']) ? round((float) $payload['received_amount'] / $rate, 2) : $neededUsd);

        if ($receivedUsd < $neededUsd) {
            throw new InvalidArgumentException("El monto recibido en USD ($receivedUsd) es menor al total requerido en USD ($neededUsd a tasa {$rate} VES/USD).");
        }

        $changeUsd = round($receivedUsd - $neededUsd, 2);
        $changeVes = round($changeUsd * $rate, 2);

        return [
            'success' => true,
            'transaction_id' => 'CASH-USD-'.strtoupper(bin2hex(random_bytes(4))),
            'message' => "Pago en efectivo USD recibido exitosamente (Tasa: {$rate} VES/USD).",
            'change' => $changeVes,
            'change_usd' => $changeUsd,
            'exchange_rate' => $rate,
            'currency' => 'USD',
        ];
    }
}
