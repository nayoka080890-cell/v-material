<?php

namespace App\Http\Requests\CustomerReturn;

use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is already gated by the 'can:manage-customer-returns' middleware.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'return_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'gte:0'],
            // Tùy chọn: tham khảo dòng Sales Order gốc (giá bán gần đây) và/hoặc cuộn tôn gốc (kế thừa giá
            // vốn) — không bắt buộc, kiểm tra chi tiết (thuộc đúng khách hàng/sản phẩm) xử lý trong controller.
            'items.*.sales_order_item_id' => ['nullable', 'integer', 'exists:sales_order_items,id'],
            'items.*.original_inventory_source_id' => ['nullable', 'integer', 'exists:inventory_sources,id'],
        ];
    }
}
