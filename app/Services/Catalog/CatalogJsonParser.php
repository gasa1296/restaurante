<?php

namespace App\Services\Catalog;

use App\Models\Product;
use InvalidArgumentException;

class CatalogJsonParser
{
    /**
     * Decode and validate raw JSON string into an associative or list array.
     *
     * @return array<int|string, mixed>
     */
    public function decodeJson(string $jsonString): array
    {
        $jsonString = trim($jsonString);
        if ($jsonString === '') {
            throw new InvalidArgumentException('El contenido JSON proporcionado está vacío.');
        }

        $data = json_decode($jsonString, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new InvalidArgumentException('Error de sintaxis en el archivo JSON: '.json_last_error_msg());
        }

        if (! is_array($data)) {
            throw new InvalidArgumentException('El JSON debe contener un objeto o una lista de productos.');
        }

        return $data;
    }

    /**
     * Parse input data into categorized buckets.
     *
     * @param  array<int|string, mixed>  $data
     * @return array{
     *     categories: list<array<string, mixed>>,
     *     raw_materials: list<array<string, mixed>>,
     *     simple_products: list<array<string, mixed>>,
     *     compound_products: list<array<string, mixed>>
     * }
     */
    public function parseInputStructure(array $data): array
    {
        $categories = $this->extractRecordList($data['categories'] ?? $data['categorias'] ?? []);
        $rawMaterials = $this->extractRecordList($data['raw_materials'] ?? $data['materias_primas'] ?? []);
        $simpleProducts = $this->extractRecordList($data['simple_products'] ?? $data['productos_simples'] ?? []);
        $compoundProducts = $this->extractRecordList($data['compound_products'] ?? $data['productos_compuestos'] ?? $data['compuestos'] ?? []);

        $genericItems = [];
        foreach (['products', 'productos', 'catalog'] as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                $genericItems = array_merge($genericItems, $this->extractRecordList($data[$key]));
            }
        }

        if (array_is_list($data) && $data !== []) {
            $genericItems = array_merge($genericItems, $this->extractRecordList($data));
        }

        foreach ($genericItems as $item) {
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
            'categories' => $categories,
            'raw_materials' => $rawMaterials,
            'simple_products' => $simpleProducts,
            'compound_products' => $compoundProducts,
        ];
    }

    /**
     * Detect inventory type from item data.
     *
     * @param  array<string, mixed>  $item
     */
    public function detectInventoryType(array $item): string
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

        $hasRecipes = ! empty($item['recipes']) || ! empty($item['ingredientes']) || ! empty($item['receta']) || ! empty($item['ingredients']);
        if ($hasRecipes) {
            return Product::TYPE_COMPOUND;
        }

        $price = (float) ($item['price'] ?? $item['precio'] ?? 0);
        $uom = mb_strtolower(trim((string) ($item['unit_of_measure'] ?? $item['unit'] ?? $item['unidad'] ?? '')));
        if ($price === 0.0 && in_array($uom, ['kg', 'gr', 'g', 'l', 'ml'], true)) {
            return Product::TYPE_RAW_MATERIAL;
        }

        return Product::TYPE_SIMPLE;
    }

    /**
     * Normalize station string.
     */
    public function normalizeStation(string $station): string
    {
        $normalized = mb_strtolower(trim($station));

        if (in_array($normalized, ['bar', 'barra', 'bebidas', 'tragos', 'licores'], true)) {
            return Product::STATION_BAR;
        }

        return Product::STATION_KITCHEN;
    }

    /**
     * Filter an untyped input into a clean list of associative arrays.
     *
     * @return list<array<string, mixed>>
     */
    protected function extractRecordList(mixed $input): array
    {
        if (! is_array($input)) {
            return [];
        }

        $records = [];
        foreach ($input as $row) {
            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $records[] = $row;
            }
        }

        return $records;
    }
}
