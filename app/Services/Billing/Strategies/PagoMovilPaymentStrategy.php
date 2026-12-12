<?php

namespace App\Services\Billing\Strategies;

use App\Models\Invoice;

class PagoMovilPaymentStrategy extends AbstractReferencePaymentStrategy
{
    public function getKey(): string
    {
        return Invoice::METHOD_PAGO_MOVIL;
    }

    public function getLabel(): string
    {
        return 'Pago Móvil';
    }

    protected function getTransactionPrefix(): string
    {
        return 'PM';
    }

    protected function getMissingReferenceMessage(): string
    {
        return 'El ID de Operación / Referencia Bancaria es obligatorio para pagos con Pago Móvil.';
    }

    protected function getSuccessMessage(string $reference): string
    {
        return "Pago Móvil validado exitosamente con referencia [{$reference}].";
    }
}
