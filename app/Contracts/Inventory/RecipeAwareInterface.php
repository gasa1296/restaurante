<?php

namespace App\Contracts\Inventory;

use Illuminate\Support\Collection;

interface RecipeAwareInterface
{
    /**
     * @return Collection<int, mixed>
     */
    public function getIngredients(): Collection;

    public function calculateTheoreticalAvailableStock(): float;
}
