<?php

namespace App\Services\Billing\Strategies;

use App\Models\Invoice;

class CashUsdPaymentStrategy extends AbstractForeignCashStrategy
{
    public function getKey(): string
    {
        return Invoice::METHOD_CASH_USD;
    }

    public function getLabel(): string
    {
        return 'Efectivo ($ USD)';
    }

    public function getCurrency(): string
    {
        return 'USD';
    }

    protected function getReceivedPayloadKey(): string
    {
        return 'received_usd';
    }
}
