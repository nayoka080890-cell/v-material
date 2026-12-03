<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is already gated by the 'can:manage-products' middleware.
        return true;
    }

    // Giá nhập/giá bán không bắt buộc khi tạo mới — với Tôn/Sắt/hàng thường, giá thực tế chỉ biết
    // được sau lần Nhận hàng đầu tiên (PurchaseReceivingController sẽ tự cập nhật lại). Chuẩn hóa
    // chuỗi rỗng về null ở đây để tránh ghi nhầm '' vào cột decimal.
    protected function prepareForValidation(): void
    {
        $this->merge([
            'purchase_price' => $this->filled('purchase_price') ? $this->input('purchase_price') : null,
            'selling_price' => $this->filled('selling_price') ? $this->input('selling_price') : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:100', 'unique:products,sku'],
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'purchase_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'sale_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'product_type' => ['sometimes', 'string', 'in:standard,ton,sat,van'],
            'specification' => ['nullable', 'string', 'max:255'],
            'length' => ['nullable', 'numeric', 'min:0'],
            'width' => ['nullable', 'numeric', 'min:0'],
            'thickness' => ['nullable', 'numeric', 'min:0'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'selling_price' => ['nullable', 'numeric', 'min:0'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }
}
