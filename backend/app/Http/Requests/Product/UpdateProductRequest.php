<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is already gated by the 'can:manage-products' middleware.
        return true;
    }

    // Cho phép xóa trống giá nhập/giá bán đã có (đồng bộ với StoreProductRequest) — nếu nhân viên
    // gửi chuỗi rỗng, chuẩn hóa thành null thay vì để lọt '' vào validate 'numeric'. Chỉ áp dụng khi
    // field thực sự có mặt trong request (tránh biến "không gửi field" thành "xóa về 0").
    protected function prepareForValidation(): void
    {
        foreach (['purchase_price', 'selling_price'] as $field) {
            if ($this->has($field) && ! $this->filled($field)) {
                $this->merge([$field => null]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sku' => [
                'sometimes', 'required', 'string', 'max:100',
                Rule::unique('products', 'sku')->ignore($this->route('product')),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'category_id' => ['sometimes', 'required', 'integer', 'exists:categories,id'],
            'unit_id' => ['sometimes', 'required', 'integer', 'exists:units,id'],
            'purchase_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'sale_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'product_type' => ['sometimes', 'string', 'in:standard,ton,sat,van'],
            'specification' => ['nullable', 'string', 'max:255'],
            'length' => ['nullable', 'numeric', 'min:0'],
            'width' => ['nullable', 'numeric', 'min:0'],
            'thickness' => ['nullable', 'numeric', 'min:0'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'purchase_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'selling_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }
}
