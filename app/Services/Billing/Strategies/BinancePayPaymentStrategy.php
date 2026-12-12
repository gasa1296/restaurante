<?php

namespace App\Services\Billing\Strategies;

use App\Models\Invoice;

class BinancePayPaymentStrategy extends AbstractReferencePaymentStrategy
{
    public function getKey(): string
    {
        return Invoice::METHOD_BINANCE_PAY;
    }

    public function getLabel(): string
    {
        return 'Binance Pay (USDT)';
    }

    public function isForeignCurrency(): bool
    {
        return true;
    }

    public function getCurrency(): string
    {
        return 'USD';
    }

    protected function getTransactionPrefix(): string
    {
        return 'BINANCE';
    }

    protected function getMissingReferenceMessage(): string
    {
        return 'El ID de Orden / Transacción Binance Pay (TXID) es obligatorio.';
    }

    protected function getSuccessMessage(string $reference): string
    {
        return "Pago en criptomoneda / USDT procesado mediante Binance Pay con TXID [{$reference}].";
    }
}
