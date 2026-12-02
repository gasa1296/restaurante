<?php

namespace App\Models;

use App\Casts\CentIntegerCast;
use App\Contracts\Inventory\CostableInterface;
use App\Contracts\Inventory\RecipeAwareInterface;
use App\Contracts\Inventory\StockableInterface;
use App\Contracts\Orders\SellableInterface;
use App\Services\Currency\ExchangeRateService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int|null $category_id
 * @property string $name
 * @property string $sku
 * @property string|null $code
 * @property float $price
 * @property float $cost
 * @property float $average_cost
 * @property string $inventory_type
 * @property string $station
 * @property string|null $unit_of_measure
 * @property float $current_stock
 * @property float $minimum_stock
 * @property string|null $image_url
 * @property bool $is_active
 * @property bool $allow_notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Category|null $category
 */
#[Fillable([
    'category_id',
    'name',
    'sku',
    'code',
    'price',
    'currency',
    'promotional_price',
    'promo_starts_at',
    'promo_ends_at',
    'cost',
    'average_cost',
    'tax_rate',
    'inventory_type',
    'station',
    'unit_of_measure',
    'available_from',
    'available_to',
    'current_stock',
    'minimum_stock',
    'image_url',
    'is_active',
    'allow_notes',
])]
class Product extends Model implements CostableInterface, RecipeAwareInterface, SellableInterface, StockableInterface
{
    public const TYPE_RAW_MATERIAL = 'raw_material';

    public const TYPE_SIMPLE = 'simple_product';

    public const TYPE_COMPOUND = 'compound_product';

    public const STATION_KITCHEN = 'kitchen';

    public const STATION_BAR = 'bar';

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            if (empty($product->code) && ! empty($product->sku)) {
                $product->code = $product->sku;
            } elseif (empty($product->sku) && ! empty($product->code)) {
                $product->sku = $product->code;
            }

            if (! isset($product->attributes['average_cost']) || $product->attributes['average_cost'] === null) {
                $product->average_cost = $product->cost ?? 0;
            }
            if (! isset($product->attributes['cost']) || $product->attributes['cost'] === null) {
                $product->cost = $product->average_cost ?? 0;
            }
            if (empty($product->currency)) {
                $product->currency = 'VES';
            }
            if (! isset($product->attributes['tax_rate']) || $product->attributes['tax_rate'] === null) {
                $product->tax_rate = 16.00;
            }
        });
    }

    public function setCodeAttribute($value): void
    {
        $this->attributes['code'] = $value;
        if (empty($this->attributes['sku'])) {
            $this->attributes['sku'] = $value;
        }
    }

    public function setSkuAttribute($value): void
    {
        $this->attributes['sku'] = $value;
        if (empty($this->attributes['code'])) {
            $this->attributes['code'] = $value;
        }
    }

    public function setAverageCostAttribute($value): void
    {
        $castValue = (new CentIntegerCast)->set($this, 'average_cost', $value, $this->attributes);
        $this->attributes['average_cost'] = $castValue;
        if (! isset($this->attributes['cost']) || $this->attributes['cost'] == 0) {
            $this->attributes['cost'] = $castValue;
        }
    }

    public function setCostAttribute($value): void
    {
        $castValue = (new CentIntegerCast)->set($this, 'cost', $value, $this->attributes);
        $this->attributes['cost'] = $castValue;
        if (! isset($this->attributes['average_cost']) || $this->attributes['average_cost'] == 0) {
            $this->attributes['average_cost'] = $castValue;
        }
    }

    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'price' => CentIntegerCast::class,
            'promotional_price' => CentIntegerCast::class,
            'promo_starts_at' => 'datetime',
            'promo_ends_at' => 'datetime',
            'cost' => CentIntegerCast::class,
            'average_cost' => CentIntegerCast::class,
            'current_stock' => CentIntegerCast::class,
            'minimum_stock' => CentIntegerCast::class,
            'is_active' => 'boolean',
            'allow_notes' => 'boolean',
            'currency' => 'string',
            'tax_rate' => CentIntegerCast::class,
        ];
    }

    public function getId(): int
    {
        return (int) $this->id;
    }

    public function getName(): string
    {
        return (string) $this->name;
    }

    public function getSku(): string
    {
        return (string) $this->sku;
    }

    public function getPrice(): float
    {
        return (float) $this->price;
    }

    public function getStation(): string
    {
        return (string) $this->station;
    }

    public function hasActivePromotion(?Carbon $now = null): bool
    {
        if ($this->promotional_price === null) {
            return false;
        }

        $check = $now ?? now();

        if ($this->promo_starts_at && $check->lt($this->promo_starts_at)) {
            return false;
        }

        if ($this->promo_ends_at && $check->gt($this->promo_ends_at)) {
            return false;
        }

        return true;
    }

    public function getEffectivePrice(?Carbon $now = null): float
    {
        return $this->hasActivePromotion($now)
            ? (float) $this->promotional_price
            : (float) $this->price;
    }

    public function getPriceInCurrency(string $targetCurrency = 'VES', ?Carbon $now = null): float
    {
        $nominal = $this->getEffectivePrice($now);
        $sourceCurrency = strtoupper($this->currency ?: 'VES');
        $targetCurrency = strtoupper($targetCurrency);

        if ($sourceCurrency === $targetCurrency) {
            return round($nominal, 2);
        }

        return app(ExchangeRateService::class)->convert($nominal, $sourceCurrency, $targetCurrency);
    }

    public function getPriceVes(?Carbon $now = null): float
    {
        return $this->getPriceInCurrency('VES', $now);
    }

    public function getPriceUsd(?Carbon $now = null): float
    {
        return $this->getPriceInCurrency('USD', $now);
    }

    public function getPriceEur(?Carbon $now = null): float
    {
        return $this->getPriceInCurrency('EUR', $now);
    }

    public function getTaxRate(): float
    {
        return (float) ($this->tax_rate ?? 16.00);
    }

    public function isAvailableNow(?Carbon $now = null): bool
    {
        if (! $this->available_from || ! $this->available_to) {
            return true;
        }

        $currentTime = ($now ?? now())->format('H:i:s');
        $from = strlen($this->available_from) === 5 ? $this->available_from.':00' : $this->available_from;
        $to = strlen($this->available_to) === 5 ? $this->available_to.':00' : $this->available_to;

        if ($from <= $to) {
            return $currentTime >= $from && $currentTime <= $to;
        }

        return $currentTime >= $from || $currentTime <= $to;
    }

    public function getCurrentStock(): float
    {
        if ($this->inventory_type === self::TYPE_SIMPLE || $this->inventory_type === self::TYPE_RAW_MATERIAL) {
            return (float) $this->current_stock;
        }

        if ($this->inventory_type === self::TYPE_COMPOUND) {
            return $this->calculateTheoreticalAvailableStock();
        }

        return (float) $this->current_stock;
    }

    public function getUnitOfMeasure(): string
    {
        if (! empty($this->unit_of_measure)) {
            return (string) $this->unit_of_measure;
        }

        return 'pza';
    }

    public function getAverageCost(): float
    {
        return (float) ($this->average_cost ?: $this->cost);
    }

    public function getCost(): float
    {
        return $this->getAverageCost();
    }

    public function calculateWeightedAverageCost(float $incomingQty, float $incomingUnitPrice): float
    {
        $currentQty = max(0, $this->getCurrentStock());
        $currentCost = $this->getAverageCost();

        $totalQty = $currentQty + $incomingQty;
        if ($totalQty <= 0) {
            return $incomingUnitPrice;
        }

        $totalValue = ($currentQty * $currentCost) + ($incomingQty * $incomingUnitPrice);

        return round($totalValue / $totalQty, 4);
    }

    public function updateStock(float $quantityDelta, float $newAverageCost): void
    {
        $this->current_stock += $quantityDelta;
        $this->cost = $newAverageCost;
        $this->average_cost = $newAverageCost;
        $this->save();
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<Recipe, $this>
     */
    public function recipes(): HasMany
    {
        return $this->hasMany(Recipe::class);
    }

    /**
     * @return Collection<int, Recipe>
     */
    public function getIngredients(): Collection
    {
        return $this->recipes()->with('ingredient')->get();
    }

    public function calculateTheoreticalAvailableStock(array $visitedIds = []): float
    {
        if (in_array($this->id, $visitedIds, true)) {
            return 0.0;
        }
        $visitedIds[] = $this->id;

        if ($this->inventory_type === self::TYPE_SIMPLE || $this->inventory_type === self::TYPE_RAW_MATERIAL) {
            return (float) $this->current_stock;
        }

        $recipes = $this->getIngredients();
        if ($recipes->isEmpty()) {
            return 0.0;
        }

        $servings = [];

        foreach ($recipes as $recipe) {
            $ingredient = $recipe->ingredient;
            if (! $ingredient instanceof StockableInterface) {
                return 0.0;
            }

            $availableStock = ($ingredient instanceof Product && $ingredient->inventory_type === self::TYPE_COMPOUND)
                ? $ingredient->calculateTheoreticalAvailableStock($visitedIds)
                : $ingredient->getCurrentStock();

            $qtyNeeded = (float) $recipe->quantity;

            if ($qtyNeeded <= 0) {
                continue;
            }

            $yield = (float) ($recipe->yield_factor > 0 ? $recipe->yield_factor : 1.0);
            $effectivePerUnit = $qtyNeeded / $yield;

            $servings[] = floor($availableStock / $effectivePerUnit);
        }

        return empty($servings) ? 0.0 : max(0.0, (float) min($servings));
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
