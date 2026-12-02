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
        protected RecipeCostCalculator $costCalculator
    ) {}

    /**
     * Import entire catalog from a JSON string.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function importFromJson(string $jsonString, array $options = []): array
    {
        $jsonString = trim($jsonString);
        if (empty($jsonString)) {
            throw new InvalidArgumentException('El contenido JSON proporcionado está vacío.');
        }

        $data = json_decode($jsonString, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new InvalidArgumentException('Error de sintaxis en el archivo JSON: '.json_last_error_msg());
        }

        if (! is_array($data)) {
            throw new InvalidArgumentException('El JSON debe contener un objeto o una lista de productos.');
        }

        return $this->importFromArray($data, $options);
    }

    /**
     * Import entire catalog from a structured or flat array.
     *
     * @param  array<string, mixed>|list<array<string, mixed>>  $data
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function importFromArray(array $data, array $options = []): array
    {
        $updateExisting = $options['update_existing'] ?? true;
        $userId = $options['user_id'] ?? auth()->id();

        $warnings = [];
        $errors = [];

        // 1. Parse categories, raw materials, simple products and compound products
        $parsed = $this->parseInputStructure($data);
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
            &$warnings,
            &$errors
        ) {
            // Step 1: Process Categories
            $categoryMap = [];
            foreach ($categoriesData as $c) {
                $name = trim($c['name'] ?? $c['nombre'] ?? '');
                if ($name === '') {
                    continue;
                }
                $station = $this->normalizeStation($c['station'] ?? $c['estacion'] ?? 'kitchen');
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

            // Step 2: Import Raw Materials (Materias Primas)
            $createdRawMaterials = [];
            foreach ($rawMaterialsData as $rm) {
                $normalized = $this->normalizeItemAttributes($rm, Product::TYPE_RAW_MATERIAL, $categoryMap);
                if (! $normalized) {
                    $warnings[] = 'Se omitió una materia prima sin nombre o datos válidos.';

                    continue;
                }

                $sku = $normalized['sku'];
                $existing = Product::where('sku', $sku)->orWhere('code', $sku)->first();

                if ($existing && ! $updateExisting) {
                    $createdRawMaterials[$sku] = $existing;

                    continue;
                }

                $isNew = ! $existing;
                $oldStock = $existing ? (float) $existing->current_stock : 0.0;

                /** @var Product $product */
                $product = $existing ?? new Product;
                $product->fill($normalized);
                $product->inventory_type = Product::TYPE_RAW_MATERIAL;
                $product->price = 0.0;
                $product->save();

                $createdRawMaterials[$sku] = $product;
                $createdRawMaterials[$product->id] = $product;
                $rawMaterialsCount++;
            }

            // Step 3: Import Simple Products (Productos Simples)
            foreach ($simpleProductsData as $sp) {
                $normalized = $this->normalizeItemAttributes($sp, Product::TYPE_SIMPLE, $categoryMap);
                if (! $normalized) {
                    $warnings[] = 'Se omitió un producto simple sin nombre o datos válidos.';

                    continue;
                }

                $sku = $normalized['sku'];
                $existing = Product::where('sku', $sku)->orWhere('code', $sku)->first();

                if ($existing && ! $updateExisting) {
                    continue;
                }

                $isNew = ! $existing;
                $oldStock = $existing ? (float) $existing->current_stock : 0.0;

                /** @var Product $product */
                $product = $existing ?? new Product;
                $product->fill($normalized);
                $product->inventory_type = Product::TYPE_SIMPLE;
                $product->save();

                $simpleProductsCount++;
            }

            // Step 4: Import Compound Products (Productos Compuestos / Platillos con Recetas)
            $savedCompoundProducts = [];
            foreach ($compoundProductsData as $cp) {
                $normalized = $this->normalizeItemAttributes($cp, Product::TYPE_COMPOUND, $categoryMap);
                if (! $normalized) {
                    $warnings[] = 'Se omitió un producto compuesto sin nombre o datos válidos.';

                    continue;
                }

                $sku = $normalized['sku'];
                $existing = Product::where('sku', $sku)->orWhere('code', $sku)->first();

                if ($existing && ! $updateExisting) {
                    $savedCompoundProducts[] = [
                        'model' => $existing,
                        'raw_data' => $cp,
                    ];

                    continue;
                }

                /** @var Product $product */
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

            // Step 5: Link Recipes and Ingredients for Compound Products
            foreach ($savedCompoundProducts as $entry) {
                /** @var Product $product */
                $product = $entry['model'];
                $raw = $entry['raw_data'];

                $recipes = $raw['recipes']
                    ?? $raw['ingredientes']
                    ?? $raw['receta']
                    ?? $raw['ingredients']
                    ?? [];

                if (! is_array($recipes)) {
                    continue;
                }

                // If recipes are explicitly defined in JSON, sync them
                if (! empty($recipes)) {
                    Recipe::where('product_id', $product->id)->delete();

                    foreach ($recipes as $r) {
                        $ingredient = $this->resolveIngredient($r);

                        if (! $ingredient) {
                            $ingIdText = $r['sku'] ?? $r['code'] ?? $r['codigo'] ?? $r['name'] ?? $r['nombre'] ?? json_encode($r);
                            $warnings[] = "Ingrediente [{$ingIdText}] no encontrado para la receta de [{$product->name}].";

                            continue;
                        }

                        $quantity = (float) ($r['quantity'] ?? $r['cantidad'] ?? $r['qty'] ?? 1.0);
                        if ($quantity <= 0) {
                            $quantity = 1.0;
                        }

                        $yield = (float) ($r['yield_factor'] ?? $r['rendimiento'] ?? $r['yield'] ?? 1.0);
                        if ($yield > 1.0 && $yield <= 100.0) {
                            $yield = $yield / 100.0;
                        }
                        if ($yield <= 0) {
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
            }

            // Step 6: Recalculate theoretical unit costs and margins
            foreach ($savedCompoundProducts as $entry) {
                /** @var Product $product */
                $product = $entry['model'];
                $product->refresh();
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
            'errors' => $errors,
        ];
    }

    /**
     * Resolve an ingredient model from recipe input data.
     */
    protected function resolveIngredient(array $r): ?Product
    {
        // 1. By SKU or Code
        $sku = $r['sku'] ?? $r['code'] ?? $r['codigo'] ?? $r['ingredient_sku'] ?? null;
        if (! empty($sku)) {
            $found = Product::where('sku', $sku)->orWhere('code', $sku)->first();
            if ($found) {
                return $found;
            }
        }

        // 2. By ID
        $id = $r['ingredient_id'] ?? $r['id'] ?? null;
        if (! empty($id) && is_numeric($id)) {
            $found = Product::find((int) $id);
            if ($found) {
                return $found;
            }
        }

        // 3. By Name
        $name = $r['name'] ?? $r['nombre'] ?? $r['ingredient_name'] ?? null;
        if (! empty($name)) {
            $found = Product::where('name', $name)->first();
            if ($found) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Parse input data into categorized buckets.
     *
     * @param  array<string, mixed>|list<array<string, mixed>>  $data
     * @return array{categories: array, raw_materials: array, simple_products: array, compound_products: array}
     */
    protected function parseInputStructure(array $data): array
    {
        $categories = $data['categories'] ?? $data['categorias'] ?? [];
        $rawMaterials = $data['raw_materials'] ?? $data['materias_primas'] ?? [];
        $simpleProducts = $data['simple_products'] ?? $data['productos_simples'] ?? [];
        $compoundProducts = $data['compound_products'] ?? $data['productos_compuestos'] ?? $data['compuestos'] ?? [];

        // Check if there is a general "products" or "productos" or flat list
        $genericItems = [];
        if (isset($data['products']) && is_array($data['products'])) {
            $genericItems = array_merge($genericItems, $data['products']);
        }
        if (isset($data['productos']) && is_array($data['productos'])) {
            $genericItems = array_merge($genericItems, $data['productos']);
        }
        if (isset($data['catalog']) && is_array($data['catalog'])) {
            $genericItems = array_merge($genericItems, $data['catalog']);
        }

        // Flat array of products
        if (array_is_list($data) && ! empty($data)) {
            $genericItems = array_merge($genericItems, $data);
        }

        foreach ($genericItems as $item) {
            if (! is_array($item)) {
                continue;
            }

            $type = $this->detectInventoryType($item);

            if ($type === Product::TYPE_RAW_MATERIAL) {
                $rawMaterials[] = $item;
            } elseif ($type === Product::TYPE_COMPOUND) {
                $compoundProducts[] = $item;
            } else {
                $simpleProducts[] = $item;
            }
        }

        return [
            'categories' => is_array($categories) ? $categories : [],
            'raw_materials' => is_array($rawMaterials) ? $rawMaterials : [],
            'simple_products' => is_array($simpleProducts) ? $simpleProducts : [],
            'compound_products' => is_array($compoundProducts) ? $compoundProducts : [],
        ];
    }

    /**
     * Detect inventory type from item data.
     */
    protected function detectInventoryType(array $item): string
    {
        $type = mb_strtolower(trim((string) ($item['inventory_type'] ?? $item['tipo'] ?? $item['tipo_inventario'] ?? $item['type'] ?? '')));

        if (in_array($type, ['raw_material', 'raw', 'materia_prima', 'insumo', 'materia-prima'], true)) {
            return Product::TYPE_RAW_MATERIAL;
        }

        if (in_array($type, ['compound_product', 'compound', 'composite', 'producto_compuesto', 'compuesto', 'receta', 'combo'], true)) {
            return Product::TYPE_COMPOUND;
        }

        if (in_array($type, ['simple_product', 'simple', 'producto_simple', 'directo'], true)) {
            return Product::TYPE_SIMPLE;
        }

        // Auto-detect based on recipes/ingredients
        $hasRecipes = ! empty($item['recipes']) || ! empty($item['ingredientes']) || ! empty($item['receta']) || ! empty($item['ingredients']);
        if ($hasRecipes) {
            return Product::TYPE_COMPOUND;
        }

        // If price is 0 and cost is positive and unit of measure looks like ingredient (kg, gr, l, ml)
        $price = (float) ($item['price'] ?? $item['precio'] ?? 0);
        $uom = mb_strtolower(trim((string) ($item['unit_of_measure'] ?? $item['unit'] ?? $item['unidad'] ?? '')));
        if ($price === 0.0 && in_array($uom, ['kg', 'gr', 'g', 'l', 'ml'], true)) {
            return Product::TYPE_RAW_MATERIAL;
        }

        return Product::TYPE_SIMPLE;
    }

    /**
     * Normalize attributes of a single product item.
     *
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

        // Resolve Category
        $categoryId = null;
        $categoryInput = $item['category'] ?? $item['categoria'] ?? $item['category_id'] ?? $item['categoria_id'] ?? null;
        if (is_numeric($categoryInput)) {
            $categoryId = (int) $categoryInput;
        } elseif (is_string($categoryInput) && trim($categoryInput) !== '') {
            $catName = trim($categoryInput);
            $lowerCatName = mb_strtolower($catName);
            if (isset($categoryMap[$lowerCatName])) {
                $categoryId = $categoryMap[$lowerCatName];
            } else {
                $station = $this->normalizeStation($item['station'] ?? $item['estacion'] ?? 'kitchen');
                $category = Category::firstOrCreate(
                    ['name' => $catName],
                    ['station' => $station, 'is_active' => true]
                );
                $categoryMap[$lowerCatName] = $category->id;
                $categoryId = $category->id;
            }
        }

        $station = $this->normalizeStation($item['station'] ?? $item['estacion'] ?? 'kitchen');

        $price = (float) ($item['price'] ?? $item['precio'] ?? 0.0);
        $cost = (float) ($item['cost'] ?? $item['costo'] ?? $item['average_cost'] ?? $item['costo_promedio'] ?? 0.0);
        $taxRate = (float) ($item['tax_rate'] ?? $item['tasa_iva'] ?? $item['iva'] ?? 16.0);
        $currency = strtoupper(trim((string) ($item['currency'] ?? $item['moneda'] ?? 'VES')));
        if (! in_array($currency, ['VES', 'USD', 'EUR'], true)) {
            $currency = 'VES';
        }

        $currentStock = (float) ($item['current_stock'] ?? $item['stock'] ?? $item['stock_actual'] ?? $item['existencia'] ?? 0.0);
        $minimumStock = (float) ($item['minimum_stock'] ?? $item['min_stock'] ?? $item['stock_minimo'] ?? 0.0);

        $defaultUom = $defaultInventoryType === Product::TYPE_RAW_MATERIAL ? 'kg' : 'unidad';
        $uom = trim((string) ($item['unit_of_measure'] ?? $item['unit'] ?? $item['unidad'] ?? $item['unidad_medida'] ?? $defaultUom));
        if ($uom === '') {
            $uom = $defaultUom;
        }

        $isActive = (bool) ($item['is_active'] ?? $item['activo'] ?? true);
        $allowNotes = (bool) ($item['allow_notes'] ?? $item['permite_notas'] ?? ($defaultInventoryType !== Product::TYPE_RAW_MATERIAL));

        $promotionalPrice = isset($item['promotional_price']) || isset($item['precio_promocional'])
            ? (float) ($item['promotional_price'] ?? $item['precio_promocional'])
            : null;

        $promoStartsAt = $item['promo_starts_at'] ?? $item['inicio_promocion'] ?? null;
        $promoEndsAt = $item['promo_ends_at'] ?? $item['fin_promocion'] ?? null;
        $availableFrom = $item['available_from'] ?? $item['disponible_desde'] ?? null;
        $availableTo = $item['available_to'] ?? $item['disponible_hasta'] ?? null;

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
            'promo_starts_at' => $promoStartsAt,
            'promo_ends_at' => $promoEndsAt,
            'available_from' => $availableFrom,
            'available_to' => $availableTo,
        ];
    }

    /**
     * Normalize station string.
     */
    protected function normalizeStation(string $station): string
    {
        $s = mb_strtolower(trim($station));

        if (in_array($s, ['bar', 'barra', 'bebidas', 'tragos', 'licores'], true)) {
            return Product::STATION_BAR;
        }

        return Product::STATION_KITCHEN;
    }

    /**
     * Generate sample catalog array ready for JSON export/template.
     *
     * @return array<string, mixed>
     */
    public function getSampleTemplate(): array
    {
        return [
            'categorias' => [
                [
                    'nombre' => 'Hamburguesas & Carnes',
                    'estacion' => 'cocina',
                    'color' => '#f97316',
                ],
                [
                    'nombre' => 'Bebidas & Refrescos',
                    'estacion' => 'barra',
                    'color' => '#06b6d4',
                ],
            ],
            'materias_primas' => [
                [
                    'nombre' => 'Carne Molida de Res',
                    'sku' => 'RM-BEEF-01',
                    'unidad_medida' => 'kg',
                    'costo' => 120.0,
                    'stock_actual' => 50.0,
                    'stock_minimo' => 10.0,
                    'estacion' => 'cocina',
                ],
                [
                    'nombre' => 'Pan Brioche Artesanal',
                    'sku' => 'RM-BUN-01',
                    'unidad_medida' => 'pza',
                    'costo' => 8.0,
                    'stock_actual' => 100.0,
                    'stock_minimo' => 20.0,
                    'estacion' => 'cocina',
                ],
                [
                    'nombre' => 'Queso Cheddar Madurado',
                    'sku' => 'RM-CHEDDAR-01',
                    'unidad_medida' => 'kg',
                    'costo' => 160.0,
                    'stock_actual' => 15.0,
                    'stock_minimo' => 3.0,
                    'estacion' => 'cocina',
                ],
            ],
            'productos_simples' => [
                [
                    'nombre' => 'Coca-Cola 355ml',
                    'sku' => 'PROD-COCA-355',
                    'categoria' => 'Bebidas & Refrescos',
                    'precio' => 35.0,
                    'costo' => 14.0,
                    'stock_actual' => 96.0,
                    'stock_minimo' => 24.0,
                    'moneda' => 'VES',
                    'tasa_iva' => 16.0,
                    'unidad_medida' => 'unidad',
                    'estacion' => 'barra',
                ],
            ],
            'productos_compuestos' => [
                [
                    'nombre' => 'Hamburguesa Clásica con Queso',
                    'sku' => 'PROD-BURGER-01',
                    'categoria' => 'Hamburguesas & Carnes',
                    'precio' => 165.0,
                    'moneda' => 'VES',
                    'tasa_iva' => 16.0,
                    'estacion' => 'cocina',
                    'unidad_medida' => 'unidad',
                    'permite_notas' => true,
                    'ingredientes' => [
                        [
                            'sku' => 'RM-BEEF-01',
                            'cantidad' => 0.180,
                            'rendimiento' => 1.0,
                        ],
                        [
                            'sku' => 'RM-BUN-01',
                            'cantidad' => 1.0,
                            'rendimiento' => 1.0,
                        ],
                        [
                            'sku' => 'RM-CHEDDAR-01',
                            'cantidad' => 0.040,
                            'rendimiento' => 1.0,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Export existing catalog to a JSON array.
     *
     * @return array<string, mixed>
     */
    public function exportCatalog(): array
    {
        $categories = Category::orderBy('sort_order')->orderBy('name')->get()->map(function (Category $c) {
            return [
                'id' => $c->id,
                'nombre' => $c->name,
                'estacion' => $c->station,
                'icono' => $c->icon,
                'color' => $c->color,
                'orden' => $c->sort_order,
                'activo' => (bool) $c->is_active,
            ];
        })->toArray();

        $rawMaterials = Product::where('inventory_type', Product::TYPE_RAW_MATERIAL)
            ->with('category')
            ->orderBy('name')
            ->get()
            ->map(function (Product $p) {
                return [
                    'sku' => $p->sku,
                    'nombre' => $p->name,
                    'categoria' => $p->category?->name,
                    'unidad_medida' => $p->unit_of_measure,
                    'costo' => (float) $p->cost,
                    'stock_actual' => (float) $p->current_stock,
                    'stock_minimo' => (float) $p->minimum_stock,
                    'estacion' => $p->station,
                    'activo' => (bool) $p->is_active,
                ];
            })->toArray();

        $simpleProducts = Product::where('inventory_type', Product::TYPE_SIMPLE)
            ->with(['category'])
            ->orderBy('name')
            ->get()
            ->map(function (Product $p) {
                return [
                    'sku' => $p->sku,
                    'nombre' => $p->name,
                    'categoria' => $p->category?->name,
                    'precio' => (float) $p->price,
                    'moneda' => $p->currency,
                    'costo' => (float) $p->cost,
                    'tasa_iva' => (float) $p->tax_rate,
                    'stock_actual' => (float) $p->current_stock,
                    'stock_minimo' => (float) $p->minimum_stock,
                    'unidad_medida' => $p->unit_of_measure,
                    'estacion' => $p->station,
                    'activo' => (bool) $p->is_active,
                    'permite_notas' => (bool) $p->allow_notes,
                ];
            })->toArray();

        $compoundProducts = Product::where('inventory_type', Product::TYPE_COMPOUND)
            ->with(['category', 'recipes.ingredient'])
            ->orderBy('name')
            ->get()
            ->map(function (Product $p) {
                $recipes = $p->recipes->map(function (Recipe $r) {
                    return [
                        'sku' => $r->ingredient instanceof Product ? $r->ingredient->sku : null,
                        'nombre' => $r->ingredient instanceof Product ? $r->ingredient->name : null,
                        'cantidad' => (float) $r->quantity,
                        'rendimiento' => (float) $r->yield_factor,
                    ];
                })->toArray();

                return [
                    'sku' => $p->sku,
                    'nombre' => $p->name,
                    'categoria' => $p->category?->name,
                    'precio' => (float) $p->price,
                    'moneda' => $p->currency,
                    'costo_calculado' => (float) $p->cost,
                    'tasa_iva' => (float) $p->tax_rate,
                    'unidad_medida' => $p->unit_of_measure,
                    'estacion' => $p->station,
                    'activo' => (bool) $p->is_active,
                    'permite_notas' => (bool) $p->allow_notes,
                    'ingredientes' => $recipes,
                ];
            })->toArray();

        return [
            'categorias' => $categories,
            'materias_primas' => $rawMaterials,
            'productos_simples' => $simpleProducts,
            'productos_compuestos' => $compoundProducts,
        ];
    }
}
