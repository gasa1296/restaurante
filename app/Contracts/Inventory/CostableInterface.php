<?php

namespace App\Contracts\Inventory;

interface CostableInterface
{
    public function getCost(): float;

    public function calculateWeightedAverageCost(float $incomingQty, float $incomingUnitPrice): float;
}
