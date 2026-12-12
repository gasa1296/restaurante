<?php

namespace App\Services\Billing\Strategies;

use App\Models\Invoice;

class CasheaPaymentStrategy extends AbstractReferencePaymentStrategy
{
    public function getKey(): string
    {
        return Invoice::METHOD_CASHEA;
    }

    public function getLabel(): string
    {
        return 'Cashea (Cuotas)';
    }

    protected function getTransactionPrefix(): string
    {
        return 'CASHEA';
    }

    protected function getMissingReferenceMessage(): string
    {
        return 'El ID de Operación / Folio de Referencia es obligatorio para pagos con Cashea.';
    }

    protected function getSuccessMessage(string $reference): string
    {
        return "Financiamiento por cuotas Cashea procesado con folio [{$reference}].";
    }
}
