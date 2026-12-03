<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductUnitConversionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is already gated by the 'can:manage-products' middleware.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from_unit_id' => ['required', 'integer', 'exists:units,id', 'different:to_unit_id'],
            'to_unit_id' => [
                'required', 'integer', 'exists:units,id',
                Rule::unique('product_unit_conversions')->where('product_id', $this->route('product')?->id),
            ],
            'factor' => ['required', 'numeric', 'gt:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
