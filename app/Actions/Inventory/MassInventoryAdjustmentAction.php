<?php

namespace App\Actions\Inventory;

use App\Contracts\Inventory\StockableInterface;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class MassInventoryAdjustmentAction
{
    public function __construct() {}

    /**
     * Process multiple inventory adjustments atomically in a single transaction.
     *
     * @param  array<int, array{item_type: string, id: int, counted_stock: float, notes?: string|null}>  $adjustments
     * @return array{total_items: int, adjusted_items: int}
     */
    public function execute(array $adjustments, ?User $user = null, ?string $globalNotes = null): array
    {
        if (empty($adjustments)) {
            throw new InvalidArgumentException('Debe incluir al menos un ítem para realizar el ajuste masivo.');
        }

        return DB::transaction(function () use ($adjustments) {
            $adjustedCount = 0;

            foreach ($adjustments as $adj) {
                $type = $adj['item_type'] ?? 'raw_material';
                $id = (int) ($adj['id'] ?? 0);
                $counted = (float) ($adj['counted_stock'] ?? 0.0);

                if ($counted < 0) {
                    throw new InvalidArgumentException("El stock contado no puede ser negativo (Ítem ID: {$id}).");
                }

                /** @var StockableInterface|null $item */
                $item = match ($type) {
                    'raw_material' => RawMaterial::find($id),
                    'product' => Product::find($id),
                    default => null,
                };

                if (! $item) {
                    throw new InvalidArgumentException("No se encontró el ítem tipo [{$type}] con ID [{$id}].");
                }

                $beforeStock = $item->getCurrentStock();

                // Only record adjustment if there is a discrepancy
                if (round($beforeStock, 4) !== round($counted, 4)) {
                    $delta = $counted - $beforeStock;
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
