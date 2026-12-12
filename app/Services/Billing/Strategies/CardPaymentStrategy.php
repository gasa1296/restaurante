<?php

namespace App\Services\Billing\Strategies;

use App\Models\Invoice;

class CardPaymentStrategy extends AbstractReferencePaymentStrategy
{
    public function getKey(): string
    {
        return Invoice::METHOD_CARD;
    }

    public function getLabel(): string
    {
        return 'Tarjeta / Punto de Venta';
    }

    protected function getTransactionPrefix(): string
    {
        return 'CARD';
    }

    protected function getMissingReferenceMessage(): string
    {
        return 'El ID de Operación / Folio de Autorización es obligatorio para cobros con tarjeta.';
    }

    protected function getSuccessMessage(string $reference): string
    {
        return 'Cobro con tarjeta autorizado exitosamente.';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function buildTransactionId(string $reference, array $payload): string
    {
        $last4 = (string) ($payload['last4'] ?? '0000');

        return "CARD-{$last4}-AUTH-{$reference}";
    }
}
