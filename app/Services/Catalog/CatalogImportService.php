<?php

namespace App\Services\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Models\Recipe;
use App\Services\Inventory\RecipeCostCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CatalogImportService
{
    public function __construct(
        protected RecipeCostCalculator $costCalculator,
        protected CatalogJsonParser $parser,
        protected CatalogExporter $exporter
    ) {}

    /**
     * Import entire catalog from a JSON string.
     *
     * @param  array<string, mixed>  $options
     * @return array{
     *     success: bool,
     *     raw_materials_count: int,
     *     simple_products_count: int,
     *     compound_products_count: int,
     *     recipes_count: int,
     *     total_items: int,
     *     warnings: list<string>,
     *     errors: list<string>
     * }
     */
    public function importFromJson(string $jsonString, array $options = []): array
    {
        $data = $this->parser->decodeJson($jsonString);

        return $this->importFromArray($data, $options);
    }

    /**
     * Import entire catalog from a structured or flat array.
     *
     * @param  array<int|string, mixed>  $data
     * @param  array<string, mixed>  $options
     * @return array{
     *     success: bool,
     *     raw_materials_count: int,
     *     simple_products_count: int,
     *     compound_products_count: int,
     *     recipes_count: int,
     *     total_items: int,
     *     warnings: list<string>,
     *     errors: list<string>
     * }
     */
    public function importFromArray(array $data, array $options = []): array
    {
        $updateExisting = (bool) ($options['update_existing'] ?? true);

        /** @var list<string> $warnings */
        $warnings = [];

        $parsed = $this->parser->parseInputStructure($data);
        $categoriesData = $parsed['categories'];
        $rawMaterialsData = $parsed['raw_materials'];
        $simpleProductsData = $parsed['simple_products'];
        $compoundProductsData = $parsed['compound_products'];

        $rawMaterialsCount = 0;
        $simpleProductsCount = 0;
        $compoundProductsCount = 0;
        $recipesCount = 0;

        DB::transaction(function () use (
            $categoriesData,
            $rawMaterialsData,
            $simpleProductsData,
            $compoundProductsData,
            $updateExisting,
            &$rawMaterialsCount,
            &$simpleProductsCount,
            &$compoundProductsCount,
            &$recipesCount,
            &$warnings
        ): void {
            /** @var array<string, int> $categoryMap */
            $categoryMap = [];

            // Step 1: Process Categories
            foreach ($categoriesData as $c) {
                $name = trim((string) ($c['name'] ?? $c['nombre'] ?? ''));
                if ($name === '') {
                    continue;
                }

                $station = $this->parser->normalizeStation((string) ($c['station'] ?? $c['estacion'] ?? 'kitchen'));
                $category = Category::updateOrCreate(
                    ['name' => $name],
                    [
                        'station' => $station,
                        'icon' => $c['icon'] ?? $c['icono'] ?? null,
                        'color' => $c['color'] ?? null,
                        'sort_order' => (int) ($c['sort_order'] ?? $c['orden'] ?? 0),
                        'is_active' => (bool) ($c['is_active'] ?? $c['activo'] ?? true),
                    ]
                );
                $categoryMap[mb_strtolower($name)] = $category->id;
            }

            // Step 2: Import Raw Materials
            foreach ($rawMaterialsData as $rm) {
                $normalized = $this->normalizeItemAttributes($rm, Product::TYPE_RAW_MATERIAL, $categoryMap);
                if ($normalized === null) {
                    $warnings[] = 'Se omitió una materia prima sin nombre o datos válidos.';

                    continue;
                }

                $sku = (string) $normalized['sku'];
                $existing = Product::where('sku', $sku)->orWhere('code', $sku)->first();

                if ($existing !== null && ! $updateExisting) {
                    continue;
                }

                $product = $existing ?? new Product;
                $product->fill($normalized);
                $product->inventory_type = Product::TYPE_RAW_MATERIAL;
                $product->price = 0.0;
                $product->save();

                $rawMaterialsCount++;
            }

            // Step 3: Import Simple Products
            foreach ($simpleProductsData as $sp) {
                $normalized = $this->normalizeItemAttributes($sp, Product::TYPE_SIMPLE, $categoryMap);
                if ($normalized === null) {
                    $warnings[] = 'Se omitió un producto simple sin nombre o datos válidos.';

                    continue;
                }

                $sku = (string) $normalized['sku'];
                $existing = Product::where('sku', $sku)->orWhere('code', $sku)->first();

                if ($existing !== null && ! $updateExisting) {
                    continue;
                }

                $product = $existing ?? new Product;
                $product->fill($normalized);
                $product->inventory_type = Product::TYPE_SIMPLE;
                $product->save();

                $simpleProductsCount++;
            }

            // Step 4: Import Compound Products
            /** @var list<array{model: Product, raw_data: array<string, mixed>}> $savedCompoundProducts */
            $savedCompoundProducts = [];
            foreach ($compoundProductsData as $cp) {
                $normalized = $this->normalizeItemAttributes($cp, Product::TYPE_COMPOUND, $categoryMap);
                if ($normalized === null) {
                    $warnings[] = 'Se omitió un producto compuesto sin nombre o datos válidos.';

                    continue;
                }

                $sku = (string) $normalized['sku'];
                $existing = Product::where('sku', $sku)->orWhere('code', $sku)->first();

                if ($existing !== null && ! $updateExisting) {
                    $savedCompoundProducts[] = [
                        'model' => $existing,
                        'raw_data' => $cp,
                    ];

                    continue;
                }

                $product = $existing ?? new Product;
                $product->fill($normalized);
                $product->inventory_type = Product::TYPE_COMPOUND;
                $product->current_stock = 0.0;
                $product->save();

                $compoundProductsCount++;
                $savedCompoundProducts[] = [
                    'model' => $product,
                    'raw_data' => $cp,
                ];
            }

            // Step 5: Link Recipes and Ingredients (with BOM cycle validation)
            foreach ($savedCompoundProducts as $entry) {
                $product = $entry['model'];
                $raw = $entry['raw_data'];

                $recipes = $raw['recipes']
                    ?? $raw['ingredientes']
                    ?? $raw['receta']
                    ?? $raw['ingredients']
                    ?? [];

                if (! is_array($recipes) || $recipes === []) {
                    continue;
                }

                Recipe::where('product_id', $product->id)->delete();

                foreach ($recipes as $r) {
                    if (! is_array($r)) {
                        continue;
                    }

                    /** @var array<string, mixed> $r */
                    $ingredient = $this->resolveIngredient($r);

                    if ($ingredient === null) {
                        $ingIdText = (string) ($r['sku'] ?? $r['code'] ?? $r['codigo'] ?? $r['name'] ?? $r['nombre'] ?? json_encode($r));
                        $warnings[] = "Ingrediente [{$ingIdText}] no encontrado para la receta de [{$product->name}].";

                        continue;
                    }

                    if ($product->wouldCreateRecipeCycle($ingredient->id)) {
                        throw new InvalidArgumentException("Dependencia circular detectada en la receta de [{$product->name}] al incluir [{$ingredient->name}].");
                    }

                    $quantity = (float) ($r['quantity'] ?? $r['cantidad'] ?? $r['qty'] ?? 1.0);
                    if ($quantity <= 0.0) {
                        throw new InvalidArgumentException("La cantidad del ingrediente [{$ingredient->name}] en [{$product->name}] debe ser mayor a cero.");
                    }

                    $yield = (float) ($r['yield_factor'] ?? $r['rendimiento'] ?? $r['yield'] ?? 1.0);
                    if ($yield > 1.0 && $yield <= 100.0) {
                        $yield /= 100.0;
                    }
                    if ($yield <= 0.0 || $yield > 1.0) {
                        $yield = 1.0;
                    }

                    $ingredientType = $ingredient->inventory_type === Product::TYPE_RAW_MATERIAL
                        ? 'raw_material'
                        : 'product';

                    Recipe::create([
                        'product_id' => $product->id,
                        'ingredient_type' => $ingredientType,
                        'ingredient_id' => $ingredient->id,
                        'quantity' => $quantity,
                        'yield_factor' => $yield,
                    ]);

                    $recipesCount++;
                }
            }

            // Step 6: Recalculate theoretical unit costs and margins
            foreach ($savedCompoundProducts as $entry) {
                $product = $entry['model'];
                $product->refresh();
                $product->load('recipes.ingredient');
                $calculatedCost = $this->costCalculator->calculateUnitCost($product);
                $product->cost = $calculatedCost;
                $product->average_cost = $calculatedCost;
                $product->save();
            }
        });

        return [
            'success' => true,
            'raw_materials_count' => $rawMaterialsCount,
            'simple_products_count' => $simpleProductsCount,
            'compound_products_count' => $compoundProductsCount,
            'recipes_count' => $recipesCount,
            'total_items' => $rawMaterialsCount + $simpleProductsCount + $compoundProductsCount,
            'warnings' => $warnings,
            'errors' => [],
        ];
    }

    /**
     * Generate sample catalog array ready for JSON export/template.
     *
     * @return array<string, mixed>
     */
    public function getSampleTemplate(): array
    {
        return $this->exporter->getSampleTemplate();
    }

    /**
     * Export existing catalog to a JSON array.
     *
     * @return array<string, mixed>
     */
    public function exportCatalog(): array
    {
        return $this->exporter->exportCatalog();
    }

    /**
     * Resolve an ingredient model from recipe input data.
     *
     * @param  array<string, mixed>  $r
     */
    protected function resolveIngredient(array $r): ?Product
    {
        $sku = $r['sku'] ?? $r['code'] ?? $r['codigo'] ?? $r['ingredient_sku'] ?? null;
        if (is_string($sku) && trim($sku) !== '') {
            $trimmedSku = trim($sku);
            $found = Product::where('sku', $trimmedSku)->orWhere('code', $trimmedSku)->first();
            if ($found !== null) {
                return $found;
            }
        }

        $id = $r['ingredient_id'] ?? $r['id'] ?? null;
        if (is_numeric($id) && (int) $id > 0) {
            $found = Product::find((int) $id);
            if ($found !== null) {
                return $found;
            }
        }

        $name = $r['name'] ?? $r['nombre'] ?? $r['ingredient_name'] ?? null;
        if (is_string($name) && trim($name) !== '') {
            $found = Product::where('name', trim($name))->first();
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Normalize and validate attributes of a single product item.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, int>  $categoryMap
     * @return array<string, mixed>|null
     */
    protected function normalizeItemAttributes(array $item, string $defaultInventoryType, array &$categoryMap): ?array
    {
        $name = trim((string) ($item['name'] ?? $item['nombre'] ?? $item['title'] ?? ''));
        if ($name === '') {
            return null;
        }

        $sku = trim((string) ($item['sku'] ?? $item['code'] ?? $item['codigo'] ?? ''));
        if ($sku === '') {
            $prefix = match ($defaultInventoryType) {
                Product::TYPE_RAW_MATERIAL => 'RM-',
                Product::TYPE_COMPOUND => 'PROD-BOM-',
                default => 'PROD-',
            };
            $sku = $prefix.Str::upper(Str::slug($name, '-'));
        }

        $categoryId = $this->resolveCategoryId($item, $categoryMap, $name);
        $station = $this->parser->normalizeStation((string) ($item['station'] ?? $item['estacion'] ?? 'kitchen'));

        $price = (float) ($item['price'] ?? $item['precio'] ?? 0.0);
        $cost = (float) ($item['cost'] ?? $item['costo'] ?? $item['average_cost'] ?? $item['costo_promedio'] ?? 0.0);
        $taxRate = (float) ($item['tax_rate'] ?? $item['tasa_iva'] ?? $item['iva'] ?? 16.0);
        $currentStock = (float) ($item['current_stock'] ?? $item['stock'] ?? $item['stock_actual'] ?? $item['existencia'] ?? 0.0);
        $minimumStock = (float) ($item['minimum_stock'] ?? $item['min_stock'] ?? $item['stock_minimo'] ?? 0.0);

        $promotionalPrice = isset($item['promotional_price']) || isset($item['precio_promocional'])
            ? (float) ($item['promotional_price'] ?? $item['precio_promocional'])
            : null;

        if ($price < 0.0) {
            throw new InvalidArgumentException("El precio de [{$name}] no puede ser negativo.");
        }

        if ($cost < 0.0) {
            throw new InvalidArgumentException("El costo de [{$name}] no puede ser negativo.");
        }

        if ($currentStock < 0.0 || $minimumStock < 0.0) {
            throw new InvalidArgumentException("El stock actual o mínimo de [{$name}] no puede ser negativo.");
        }

        if ($promotionalPrice !== null && $promotionalPrice < 0.0) {
            throw new InvalidArgumentException("El precio promocional de [{$name}] no puede ser negativo.");
        }

        if ($taxRate < 0.0 || $taxRate > 100.0) {
            throw new InvalidArgumentException("La tasa de IVA de [{$name}] debe estar entre 0 y 100.");
        }

        $currency = strtoupper(trim((string) ($item['currency'] ?? $item['moneda'] ?? 'VES')));
        if (! in_array($currency, ['VES', 'USD', 'EUR'], true)) {
            $currency = 'VES';
        }

        $defaultUom = $defaultInventoryType === Product::TYPE_RAW_MATERIAL ? 'kg' : 'unidad';
        $uom = trim((string) ($item['unit_of_measure'] ?? $item['unit'] ?? $item['unidad'] ?? $item['unidad_medida'] ?? $defaultUom));
        if ($uom === '') {
            $uom = $defaultUom;
        }

        $isActive = (bool) ($item['is_active'] ?? $item['activo'] ?? true);
        $allowNotes = (bool) ($item['allow_notes'] ?? $item['permite_notas'] ?? ($defaultInventoryType !== Product::TYPE_RAW_MATERIAL));

        return [
            'name' => $name,
            'sku' => $sku,
            'code' => $sku,
            'category_id' => $categoryId,
            'price' => $price,
            'currency' => $currency,
            'cost' => $cost,
            'average_cost' => $cost,
            'tax_rate' => $taxRate,
            'station' => $station,
            'unit_of_measure' => $uom,
            'current_stock' => $currentStock,
            'minimum_stock' => $minimumStock,
            'is_active' => $isActive,
            'allow_notes' => $allowNotes,
            'promotional_price' => $promotionalPrice,
            'promo_starts_at' => $item['promo_starts_at'] ?? $item['inicio_promocion'] ?? null,
            'promo_ends_at' => $item['promo_ends_at'] ?? $item['fin_promocion'] ?? null,
            'available_from' => $item['available_from'] ?? $item['disponible_desde'] ?? null,
            'available_to' => $item['available_to'] ?? $item['disponible_hasta'] ?? null,
        ];
    }

    /**
     * Resolve or create a category ID for an imported item.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, int>  $categoryMap
     */
    protected function resolveCategoryId(array $item, array &$categoryMap, string $itemName): ?int
    {
        $categoryInput = $item['category'] ?? $item['categoria'] ?? $item['category_id'] ?? $item['categoria_id'] ?? null;

        if (is_numeric($categoryInput)) {
            $categoryId = (int) $categoryInput;
            if (! Category::whereKey($categoryId)->exists()) {
                throw new InvalidArgumentException("La categoría ID [{$categoryId}] referenciada por [{$itemName}] no existe.");
            }

            return $categoryId;
        }

        if (is_string($categoryInput) && trim($categoryInput) !== '') {
            $catName = trim($categoryInput);
            $lowerCatName = mb_strtolower($catName);

            if (isset($categoryMap[$lowerCatName])) {
                return $categoryMap[$lowerCatName];
            }

            $station = $this->parser->normalizeStation((string) ($item['station'] ?? $item['estacion'] ?? 'kitchen'));
            $category = Category::firstOrCreate(
                ['name' => $catName],
                ['station' => $station, 'is_active' => true]
            );
            $categoryMap[$lowerCatName] = $category->id;

            return $category->id;
        }

        return null;
    }
}
