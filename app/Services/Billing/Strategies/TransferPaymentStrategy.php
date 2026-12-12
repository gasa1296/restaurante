<?php

namespace App\Services\Billing\Strategies;

use App\Models\Invoice;

class TransferPaymentStrategy extends AbstractReferencePaymentStrategy
{
    public function getKey(): string
    {
        return Invoice::METHOD_TRANSFER;
    }

    public function getLabel(): string
    {
        return 'Transferencia Bancaria';
    }

    protected function getTransactionPrefix(): string
    {
        return 'TRF';
    }

    protected function getMissingReferenceMessage(): string
    {
        return 'El ID de Operación / Folio de Referencia es obligatorio para transferencias bancarias.';
    }

    protected function getSuccessMessage(string $reference): string
    {
        return 'Transferencia bancaria validada correctamente.';
    }
}
