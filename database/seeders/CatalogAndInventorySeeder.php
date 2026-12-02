<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Inventory\RecipeCostCalculator;
use Illuminate\Database\Seeder;

class CatalogAndInventorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $admin = User::where('email', 'admin@restaurant.com')->first();

        // 1. Categories
        $categories = [
            'burgers' => Category::updateOrCreate(['name' => 'Hamburguesas & Carnes'], [
                'station' => Category::STATION_KITCHEN,
                'icon' => 'heroicon-o-fire',
                'color' => '#f97316',
                'sort_order' => 1,
            ]),
            'starters' => Category::updateOrCreate(['name' => 'Entradas & Acompañamientos'], [
                'station' => Category::STATION_KITCHEN,
                'icon' => 'heroicon-o-sparkles',
                'color' => '#eab308',
                'sort_order' => 2,
            ]),
            'cocktails' => Category::updateOrCreate(['name' => 'Cócteles & Licores'], [
                'station' => Category::STATION_BAR,
                'icon' => 'heroicon-o-beaker',
                'color' => '#8b5cf6',
                'sort_order' => 3,
            ]),
            'drinks' => Category::updateOrCreate(['name' => 'Bebidas & Refrescos'], [
                'station' => Category::STATION_BAR,
                'icon' => 'heroicon-o-cup-soda',
                'color' => '#06b6d4',
                'sort_order' => 4,
            ]),
        ];

        // 2. Raw Materials
        $rawMaterialsData = [
            'beef' => ['name' => 'Carne Molida de Res', 'code' => 'RM-BEEF', 'unit' => 'kg', 'stock' => 50.0, 'min' => 10.0, 'cost' => 120.0],
            'bun' => ['name' => 'Pan Brioche Artesanal', 'code' => 'RM-BUN', 'unit' => 'pza', 'stock' => 120.0, 'min' => 20.0, 'cost' => 8.0],
            'cheddar' => ['name' => 'Queso Cheddar Madurado', 'code' => 'RM-CHEDDAR', 'unit' => 'kg', 'stock' => 15.0, 'min' => 3.0, 'cost' => 160.0],
            'bacon' => ['name' => 'Tocino Ahumado', 'code' => 'RM-BACON', 'unit' => 'kg', 'stock' => 12.0, 'min' => 2.5, 'cost' => 180.0],
            'tomato' => ['name' => 'Jitomate Saladette', 'code' => 'RM-TOMATO', 'unit' => 'kg', 'stock' => 20.0, 'min' => 5.0, 'cost' => 35.0],
            'lettuce' => ['name' => 'Lechuga Francesa', 'code' => 'RM-LETTUCE', 'unit' => 'pza', 'stock' => 30.0, 'min' => 5.0, 'cost' => 15.0],
            'rum' => ['name' => 'Ron Añejo Especial', 'code' => 'RM-RUM', 'unit' => 'l', 'stock' => 10.0, 'min' => 2.0, 'cost' => 280.0],
            'mint' => ['name' => 'Hierbabuena Fresca', 'code' => 'RM-MINT', 'unit' => 'g', 'stock' => 2000.0, 'min' => 300.0, 'cost' => 0.20],
            'lime' => ['name' => 'Limón Persa', 'code' => 'RM-LIME', 'unit' => 'kg', 'stock' => 15.0, 'min' => 3.0, 'cost' => 40.0],
            'syrup' => ['name' => 'Jarabe Natural', 'code' => 'RM-SYRUP', 'unit' => 'l', 'stock' => 8.0, 'min' => 1.5, 'cost' => 50.0],
            'mineral_water' => ['name' => 'Agua Mineral Sifón', 'code' => 'RM-MINWATER', 'unit' => 'l', 'stock' => 25.0, 'min' => 5.0, 'cost' => 18.0],
        ];

        $rawMaterials = [];
        foreach ($rawMaterialsData as $key => $rm) {
            $material = RawMaterial::updateOrCreate(['code' => $rm['code']], [
                'name' => $rm['name'],
                'inventory_type' => Product::TYPE_RAW_MATERIAL,
                'unit_of_measure' => $rm['unit'],
                'current_stock' => $rm['stock'],
                'minimum_stock' => $rm['min'],
                'average_cost' => $rm['cost'],
                'is_active' => true,
            ]);

            $rawMaterials[$key] = $material;
        }

        // 3. Simple Products (direct stock)
        $simpleProductsData = [
            [
                'category' => $categories['drinks'],
                'name' => 'Coca-Cola 355ml',
                'sku' => 'PROD-COCA',
                'price' => 35.0,
                'cost' => 14.0,
                'stock' => 96.0,
                'station' => Product::STATION_BAR,
            ],
            [
                'category' => $categories['drinks'],
                'name' => 'Cerveza Corona 330ml',
                'sku' => 'PROD-CORONA',
                'price' => 50.0,
                'cost' => 22.0,
                'stock' => 72.0,
                'station' => Product::STATION_BAR,
            ],
            [
                'category' => $categories['drinks'],
                'name' => 'Agua Mineral Embotellada 600ml',
                'sku' => 'PROD-AGUA',
                'price' => 30.0,
                'cost' => 9.0,
                'stock' => 48.0,
                'station' => Product::STATION_BAR,
            ],
        ];

        foreach ($simpleProductsData as $pData) {
            $product = Product::updateOrCreate(['sku' => $pData['sku']], [
                'category_id' => $pData['category']->id,
                'name' => $pData['name'],
                'price' => $pData['price'],
                'cost' => $pData['cost'],
                'inventory_type' => Product::TYPE_SIMPLE,
                'station' => $pData['station'],
                'current_stock' => $pData['stock'],
                'is_active' => true,
                'allow_notes' => false,
            ]);
        }

        // 4. Compound Products (Dishes & Cocktails with BOM Recipes)
        $compoundProducts = [
            [
                'category' => $categories['burgers'],
                'name' => 'Hamburguesa Clásica con Queso',
                'sku' => 'PROD-CLSC-BURGER',
                'price' => 165.0,
                'station' => Product::STATION_KITCHEN,
                'recipes' => [
                    ['ingredient' => $rawMaterials['beef'], 'qty' => 0.1800, 'yield' => 1.0],
                    ['ingredient' => $rawMaterials['bun'], 'qty' => 1.0000, 'yield' => 1.0],
                    ['ingredient' => $rawMaterials['cheddar'], 'qty' => 0.0400, 'yield' => 1.0],
                    ['ingredient' => $rawMaterials['tomato'], 'qty' => 0.0400, 'yield' => 1.0],
                    ['ingredient' => $rawMaterials['lettuce'], 'qty' => 0.2000, 'yield' => 1.0],
                ],
            ],
            [
                'category' => $categories['burgers'],
                'name' => 'Hamburguesa Deluxe Tocino',
                'sku' => 'PROD-DLX-BURGER',
                'price' => 195.0,
                'station' => Product::STATION_KITCHEN,
                'recipes' => [
                    ['ingredient' => $rawMaterials['beef'], 'qty' => 0.2000, 'yield' => 1.0],
                    ['ingredient' => $rawMaterials['bun'], 'qty' => 1.0000, 'yield' => 1.0],
                    ['ingredient' => $rawMaterials['cheddar'], 'qty' => 0.0500, 'yield' => 1.0],
                    ['ingredient' => $rawMaterials['bacon'], 'qty' => 0.0500, 'yield' => 1.0],
                    ['ingredient' => $rawMaterials['tomato'], 'qty' => 0.0400, 'yield' => 1.0],
                ],
            ],
            [
                'category' => $categories['cocktails'],
                'name' => 'Cóctel Mojito Clásico',
                'sku' => 'PROD-MOJITO',
                'price' => 130.0,
                'station' => Product::STATION_BAR,
                'recipes' => [
                    ['ingredient' => $rawMaterials['rum'], 'qty' => 0.0600, 'yield' => 1.0],
                    ['ingredient' => $rawMaterials['mint'], 'qty' => 15.0000, 'yield' => 1.0],
                    ['ingredient' => $rawMaterials['lime'], 'qty' => 0.0350, 'yield' => 1.0],
                    ['ingredient' => $rawMaterials['syrup'], 'qty' => 0.0300, 'yield' => 1.0],
                    ['ingredient' => $rawMaterials['mineral_water'], 'qty' => 0.1500, 'yield' => 1.0],
                ],
            ],
        ];

        $calculator = new RecipeCostCalculator;

        foreach ($compoundProducts as $cData) {
            $recipesData = $cData['recipes'];
            unset($cData['recipes']);

            $product = Product::updateOrCreate(['sku' => $cData['sku']], [
                'category_id' => $cData['category']->id,
                'name' => $cData['name'],
                'price' => $cData['price'],
                'cost' => 0.0,
                'inventory_type' => Product::TYPE_COMPOUND,
                'station' => $cData['station'],
                'current_stock' => 0.0,
                'is_active' => true,
                'allow_notes' => true,
            ]);

            // Sync recipes
            Recipe::where('product_id', $product->id)->delete();

            foreach ($recipesData as $r) {
                Recipe::create([
                    'product_id' => $product->id,
                    'ingredient_type' => 'raw_material',
                    'ingredient_id' => $r['ingredient']->id,
                    'quantity' => $r['qty'],
                    'yield_factor' => $r['yield'],
                ]);
            }

            // Calculate theoretical cost and update
            $product->cost = $calculator->calculateUnitCost($product);
            $product->save();
        }
    }
}
