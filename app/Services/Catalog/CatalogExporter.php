<?php

namespace App\Services\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Models\Recipe;

class CatalogExporter
{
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
     * Export existing catalog to a JSON-serializable array.
     *
     * @return array<string, mixed>
     */
    public function exportCatalog(): array
    {
        $categories = Category::orderBy('sort_order')->orderBy('name')->get()->map(function (Category $c): array {
            return [
                'id' => $c->id,
                'nombre' => $c->name,
                'estacion' => $c->station,
                'icono' => $c->icon,
                'color' => $c->color,
                'orden' => $c->sort_order,
                'activo' => (bool) $c->is_active,
            ];
        })->values()->all();

        $rawMaterials = Product::where('inventory_type', Product::TYPE_RAW_MATERIAL)
            ->with('category')
            ->orderBy('name')
            ->get()
            ->map(function (Product $p): array {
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
            })->values()->all();

        $simpleProducts = Product::where('inventory_type', Product::TYPE_SIMPLE)
            ->with(['category'])
            ->orderBy('name')
            ->get()
            ->map(function (Product $p): array {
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
            })->values()->all();

        $compoundProducts = Product::where('inventory_type', Product::TYPE_COMPOUND)
            ->with(['category', 'recipes.ingredient'])
            ->orderBy('name')
            ->get()
            ->map(function (Product $p): array {
                $recipes = $p->recipes->map(function (Recipe $r): array {
                    return [
                        'sku' => $r->ingredient instanceof Product ? $r->ingredient->sku : null,
                        'nombre' => $r->ingredient instanceof Product ? $r->ingredient->name : null,
                        'cantidad' => (float) $r->quantity,
                        'rendimiento' => (float) $r->yield_factor,
                    ];
                })->values()->all();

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
            })->values()->all();

        return [
            'categorias' => $categories,
            'materias_primas' => $rawMaterials,
            'productos_simples' => $simpleProducts,
            'productos_compuestos' => $compoundProducts,
        ];
    }
}
