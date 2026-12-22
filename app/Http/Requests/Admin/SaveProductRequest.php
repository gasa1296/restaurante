<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! (bool) $this->user()?->can('catalog.manage')) {
            return false;
        }

        /** @var Product|null $product */
        $product = $this->route('product');

        if ($product instanceof Product && ! $product->isCatalogProduct()) {
            abort(404);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        return [
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'sku' => [
                'required',
                'string',
                'max:100',
                Rule::unique('products', 'sku')->ignore($product?->id),
            ],
            'price' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', Rule::in(['VES', 'USD', 'EUR'])],
            'promotional_price' => ['nullable', 'numeric', 'min:0'],
            'promo_starts_at' => ['nullable', 'date'],
            'promo_ends_at' => ['nullable', 'date'],
            'cost' => ['required', 'numeric', 'min:0'],
            'tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'inventory_type' => [
                'required',
                Rule::in(Product::CATALOG_TYPES),
            ],
            'station' => ['required', Rule::in([Product::STATION_KITCHEN, Product::STATION_BAR])],
            'available_from' => ['nullable', 'string', 'max:10'],
            'available_to' => ['nullable', 'string', 'max:10'],
            'unit_of_measure' => ['required', 'string', 'max:50'],
            'minimum_stock' => ['nullable', 'numeric', 'min:0'],
            'current_stock' => ['nullable', 'numeric', 'min:0'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'allow_notes' => ['required', 'boolean'],
        ];
    }
}
