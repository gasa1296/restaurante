<?php

namespace App\Services\Billing\Strategies;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Models\Order;
use App\Services\Currency\ExchangeRateService;
use InvalidArgumentException;

class CashEurPaymentStrategy implements PaymentGatewayStrategyInterface
{
    public function __construct(
        protected ?ExchangeRateService $currencyService = null
    ) {
        $this->currencyService = $currencyService ?? app(ExchangeRateService::class);
    }

    public function getKey(): string
    {
        return 'cash_eur';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{success: bool, transaction_id: string|null, message: string|null, change: float, exchange_rate: float, currency: string}
     */
    public function process(Order $order, float $amount, array $payload = []): array
    {
        $rate = $this->currencyService->getRate('EUR');
        $neededEur = round($amount / $rate, 2);

        $receivedEur = isset($payload['received_eur'])
            ? (float) $payload['received_eur']
            : (isset($payload['received_amount']) ? round((float) $payload['received_amount'] / $rate, 2) : $neededEur);

        if ($receivedEur < $neededEur) {
            throw new InvalidArgumentException("El monto recibido en EUR ($receivedEur) es menor al total requerido en EUR ($neededEur a tasa {$rate} VES/EUR).");
        }

        $changeEur = round($receivedEur - $neededEur, 2);
        $changeVes = round($changeEur * $rate, 2);

        return [
            'success' => true,
            'transaction_id' => 'CASH-EUR-'.strtoupper(bin2hex(random_bytes(4))),
            'message' => "Pago en efectivo EUR recibido exitosamente (Tasa: {$rate} VES/EUR).",
            'change' => $changeVes,
            'change_eur' => $changeEur,
            'exchange_rate' => $rate,
            'currency' => 'EUR',
        ];
    }
}
