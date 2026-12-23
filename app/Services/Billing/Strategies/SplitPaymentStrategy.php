<?php

namespace App\Services\Billing\Strategies;

use App\Contracts\Billing\PaymentGatewayStrategyInterface;
use App\Data\PaymentResult;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\Billing\PaymentGatewayRegistry;
use InvalidArgumentException;

class SplitPaymentStrategy implements PaymentGatewayStrategyInterface
{
    public function __construct(
        protected PaymentGatewayRegistry $registry
    ) {}

    public function getKey(): string
    {
        return Invoice::METHOD_SPLIT;
    }

    public function getLabel(): string
    {
        return 'Múltiples Métodos (Pago Mixto)';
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
        return false;
    }

    public function getCurrency(): string
    {
        return 'VES';
    }

    /**
     * Process multiple payment methods for an order.
     *
     * @param  array<string, mixed>  $payload
     */
    public function process(Order $order, float $amount, array $payload = []): PaymentResult
    {
        $payments = $payload['payments'] ?? [];

        if (! is_array($payments) || count($payments) === 0) {
            throw new InvalidArgumentException('Debe especificar al menos un método de pago en el pago múltiple.');
        }

        $totalPaid = 0.0;
        $totalChange = 0.0;
        $totalReceivedVes = 0.0;
        $processedPayments = [];
        $references = [];

        foreach ($payments as $index => $payment) {
            if (! is_array($payment)) {
                throw new InvalidArgumentException('Formato inválido en el ítem de pago #'.($index + 1).'.');
            }

            $method = (string) ($payment['method'] ?? '');
            $lineAmount = (float) ($payment['amount'] ?? 0);

            if ($method === '') {
                throw new InvalidArgumentException('El método de pago es requerido en el ítem #'.($index + 1).'.');
            }

            if ($method === Invoice::METHOD_SPLIT) {
                throw new InvalidArgumentException('No se puede anidar un pago múltiple dentro de otro.');
            }

            if ($lineAmount <= 0.0) {
                throw new InvalidArgumentException('El monto a pagar debe ser mayor a 0 en el ítem #'.($index + 1).'.');
            }

            $strategy = $this->registry->get($method);
            $ref = trim((string) ($payment['reference'] ?? $payment['operation_id'] ?? $payment['auth_code'] ?? ''));

            if ($strategy->requiresReference() && $ref === '') {
                throw new InvalidArgumentException("El ID de Operación / Referencia es obligatorio para el pago con {$method} (#".($index + 1).').');
            }

            $lineResult = $strategy->process($order, $lineAmount, $payment);

            if (! $lineResult->success) {
                throw new InvalidArgumentException($lineResult->message ?? "Falló el procesamiento para el método {$method}.");
            }

            $totalChange += $lineResult->change;
            $totalPaid += $lineAmount;
            $totalReceivedVes += round($lineAmount + $lineResult->change, 2);

            if ($ref !== '') {
                $references[] = "{$method}: {$ref}";
            } elseif ($lineResult->reference !== null && $lineResult->reference !== '') {
                $references[] = "{$method}: {$lineResult->reference}";
            }

            $lineBank = in_array($method, [Invoice::METHOD_PAGO_MOVIL, Invoice::METHOD_CARD, Invoice::METHOD_TRANSFER], true)
                ? trim((string) ($payment['bank'] ?? ''))
                : '';

            $processedPayments[] = array_merge($payment, [
                'method' => $method,
                'amount' => round($lineAmount, 2),
                'transaction_id' => $lineResult->transactionId,
                'reference' => $ref !== '' ? $ref : $lineResult->reference,
                'bank' => $lineBank !== '' ? $lineBank : null,
                'change' => $lineResult->change,
                'currency' => $lineResult->currency,
                'exchange_rate' => $lineResult->exchangeRate,
            ]);
        }

        if (abs(round($totalPaid, 2) - round($amount, 2)) > 0.02) {
            $diff = round($amount - $totalPaid, 2);
            $totalPaidFormatted = number_format($totalPaid, 2);
            $amountFormatted = number_format($amount, 2);
            throw new InvalidArgumentException("La suma de los métodos de pago (Bs. {$totalPaidFormatted}) no coincide con el total de la orden (Bs. {$amountFormatted}). Diferencia: Bs. {$diff}.");
        }

        return new PaymentResult(
            success: true,
            transactionId: 'SPLIT-'.strtoupper(bin2hex(random_bytes(4))),
            message: 'Pagos combinados recibidos y validados exitosamente.',
            change: round($totalChange, 2),
            receivedAmount: round($totalReceivedVes, 2),
            reference: implode(', ', $references) ?: 'PAGO-MIXTO',
            currency: 'VES',
            payments: $processedPayments,
        );
    }
}
