<?php

namespace App\Http\Requests\SalesOrder;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSalesOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is already gated by the 'can:manage-sales-orders' middleware.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            // Ghi chú hiển thị trên phiếu xuất hàng (issue order) — tùy chọn.
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.selling_price' => ['required', 'numeric', 'gte:0'],
            'items.*.discount' => ['nullable', 'numeric', 'gte:0'],
            'items.*.sources' => ['sometimes', 'array'],
            'items.*.sources.*.inventory_source_id' => ['required', 'integer', 'exists:inventory_sources,id'],
            'items.*.sources.*.quantity' => ['required', 'numeric', 'gt:0'],
            // Task 24 / overview §54: lý do thay đổi (tùy chọn) — hỗ trợ audit trail (WHY).
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
