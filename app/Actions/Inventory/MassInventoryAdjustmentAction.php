<?php

namespace App\Actions\Inventory;

use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class MassInventoryAdjustmentAction
{
    /**
     * Process multiple inventory adjustments atomically in a single transaction with row locks.
     *
     * @param  array<int, array{item_type?: string, id?: int, counted_stock?: float, notes?: string|null}>  $adjustments
     * @return array{total_items: int, adjusted_items: int}
     */
    public function execute(array $adjustments, ?User $user = null, ?string $globalNotes = null): array
    {
        if (empty($adjustments)) {
            throw new InvalidArgumentException('Debe incluir al menos un ítem para realizar el ajuste masivo.');
        }

        return DB::transaction(function () use ($adjustments): array {
            $adjustedCount = 0;

            foreach ($adjustments as $adj) {
                $type = $adj['item_type'] ?? 'raw_material';
                $id = (int) ($adj['id'] ?? 0);
                $counted = (float) ($adj['counted_stock'] ?? 0.0);

                if ($counted < 0.0) {
                    throw new InvalidArgumentException("El stock contado no puede ser negativo (Ítem ID: {$id}).");
                }

                /** @var Product|null $item */
                $item = match ($type) {
                    'raw_material' => RawMaterial::query()->whereKey($id)->lockForUpdate()->first(),
                    'product' => Product::query()->whereKey($id)->lockForUpdate()->first(),
                    default => null,
                };

                if ($item === null) {
                    throw new InvalidArgumentException("No se encontró el ítem tipo [{$type}] con ID [{$id}].");
                }

                if (! $item->isDirectStockManaged()) {
                    throw new InvalidArgumentException("No se puede ajustar stock físico al producto compuesto [{$item->name}].");
                }

                $beforeStock = $item->getCurrentStock();

                if (round($beforeStock, 4) !== round($counted, 4)) {
                    $delta = round($counted - $beforeStock, 4);
                    $item->updateStock($delta, $item->getAverageCost());
                    $adjustedCount++;
                }
            }

            return [
                'total_items' => count($adjustments),
                'adjusted_items' => $adjustedCount,
            ];
        });
    }
}
