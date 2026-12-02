<?php

namespace App\Services\Billing\Strategies;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\Billing\PaymentGatewayRegistry;
use InvalidArgumentException;

class SplitPaymentStrategy implements PaymentGatewayStrategyInterface
{
    public function __construct(
        protected ?PaymentGatewayRegistry $registry = null
    ) {}

    public function getKey(): string
    {
        return Invoice::METHOD_SPLIT;
    }

    /**
     * Process multiple payment methods for an order.
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *     success: bool,
     *     transaction_id: string|null,
     *     message: string|null,
     *     change: float,
     *     reference: string|null,
     *     currency: string,
     *     payments: array<int, array<string, mixed>>
     * }
     */
    public function process(Order $order, float $amount, array $payload = []): array
    {
        $registry = $this->registry ?? app(PaymentGatewayRegistry::class);
        $payments = $payload['payments'] ?? [];

        if (! is_array($payments) || count($payments) === 0) {
            throw new InvalidArgumentException('Debe especificar al menos un método de pago en el pago múltiple.');
        }

        $totalPaid = 0.0;
        $totalChange = 0.0;
        $processedPayments = [];
        $references = [];

        foreach ($payments as $index => $payment) {
            $method = (string) ($payment['method'] ?? '');
            $lineAmount = (float) ($payment['amount'] ?? 0);

            if (empty($method)) {
                throw new InvalidArgumentException('El método de pago es requerido en el ítem #'.($index + 1).'.');
            }

            if ($method === Invoice::METHOD_SPLIT) {
                throw new InvalidArgumentException('No se puede anidar un pago múltiple dentro de otro.');
            }

            if ($lineAmount <= 0) {
                throw new InvalidArgumentException('El monto a pagar debe ser mayor a 0 en el ítem #'.($index + 1).'.');
            }

            $isCash = in_array($method, [Invoice::METHOD_CASH, Invoice::METHOD_CASH_USD, Invoice::METHOD_CASH_EUR], true);
            $ref = trim((string) ($payment['reference'] ?? $payment['operation_id'] ?? $payment['auth_code'] ?? ''));

            if (! $isCash && empty($ref)) {
                throw new InvalidArgumentException("El ID de Operación / Referencia es obligatorio para el pago con {$method} (#".($index + 1).').');
            }

            $strategy = $registry->get($method);
            $lineResult = $strategy->process($order, $lineAmount, $payment);

            if (! ($lineResult['success'] ?? false)) {
                throw new InvalidArgumentException($lineResult['message'] ?? "Falló el procesamiento para el método {$method}.");
            }

            $lineChange = (float) ($lineResult['change'] ?? 0.0);
            $totalChange += $lineChange;
            $totalPaid += $lineAmount;

            if (! empty($ref)) {
                $references[] = "{$method}: {$ref}";
            } elseif (! empty($lineResult['reference'])) {
                $references[] = "{$method}: {$lineResult['reference']}";
            }

            $processedPayments[] = array_merge($payment, [
                'method' => $method,
                'amount' => $lineAmount,
                'transaction_id' => $lineResult['transaction_id'] ?? null,
                'reference' => $ref ?: ($lineResult['reference'] ?? null),
                'change' => $lineChange,
                'currency' => $lineResult['currency'] ?? ($payment['currency'] ?? 'VES'),
                'exchange_rate' => $lineResult['exchange_rate'] ?? ($payment['exchange_rate'] ?? null),
            ]);
        }

        if (abs(round($totalPaid, 2) - round($amount, 2)) > 0.02) {
            $diff = round($amount - $totalPaid, 2);
            $totalPaidFormatted = number_format($totalPaid, 2);
            $amountFormatted = number_format($amount, 2);
            throw new InvalidArgumentException("La suma de los métodos de pago (Bs. {$totalPaidFormatted}) no coincide con el total de la orden (Bs. {$amountFormatted}). Diferencia: Bs. {$diff}.");
        }

        return [
            'success' => true,
            'transaction_id' => 'SPLIT-'.strtoupper(bin2hex(random_bytes(4))),
            'reference' => implode(', ', $references) ?: 'PAGO-MIXTO',
            'message' => 'Pagos combinados recibidos y validados exitosamente.',
            'change' => round($totalChange, 2),
            'currency' => 'VES',
            'payments' => $processedPayments,
        ];
    }
}
