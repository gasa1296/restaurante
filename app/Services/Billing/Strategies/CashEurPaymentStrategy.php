<?php

namespace App\Services\Billing\Strategies;

use App\Models\Invoice;

class CashEurPaymentStrategy extends AbstractForeignCashStrategy
{
    public function getKey(): string
    {
        return Invoice::METHOD_CASH_EUR;
    }

    public function getLabel(): string
    {
        return 'Efectivo (€ EUR)';
    }

    public function getCurrency(): string
    {
        return 'EUR';
    }

    protected function getReceivedPayloadKey(): string
    {
        return 'received_eur';
    }
}
