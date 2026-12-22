<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        if (! $product instanceof Product || ! (bool) $this->user()?->can('updateStock', $product)) {
            return false;
        }

        if (! $product->isCatalogProduct()) {
            abort(404);
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_stock' => ['required', 'numeric', 'min:0'],
        ];
    }
}
