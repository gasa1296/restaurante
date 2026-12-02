<?php

namespace App\Contracts\Inventory;

interface StockableInterface
{
    public function getCurrentStock(): float;

    public function getUnitOfMeasure(): string;

    public function getAverageCost(): float;

    public function updateStock(float $quantityDelta, float $newAverageCost): void;
}
