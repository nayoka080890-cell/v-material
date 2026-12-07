<?php

namespace App\Http\Requests\SalesOrder;

use Illuminate\Foundation\Http\FormRequest;

class StoreSalesOrderRequest extends FormRequest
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
            // BR-008: customer bắt buộc, không có anonymous order trong V1.
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            // Ghi chú hiển thị trên phiếu xuất hàng (issue order) — tùy chọn.
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.selling_price' => ['required', 'numeric', 'gte:0'],
            'items.*.discount' => ['nullable', 'numeric', 'gte:0'],
            // Task 17: chỉ bắt buộc với sản phẩm tôn — kiểm tra chi tiết (bắt buộc có, khớp tổng số lượng,
            // không vượt tồn cuộn) được xử lý trong SalesOrderController vì cần tra product_type từ DB.
            'items.*.sources' => ['sometimes', 'array'],
            'items.*.sources.*.inventory_source_id' => ['required', 'integer', 'exists:inventory_sources,id'],
            'items.*.sources.*.quantity' => ['required', 'numeric', 'gt:0'],
            // Thanh toán ngay khi lập phiếu bán (tùy chọn) — "đặt cọc" chỉ là nhập số tiền ít hơn tổng hóa
            // đơn, dùng chung field này; bỏ trống hoặc amount = 0 nghĩa là "thanh toán sau" (không tạo phiếu thu).
            'payment' => ['sometimes', 'array'],
            'payment.amount' => ['nullable', 'numeric', 'gte:0'],
            'payment.method' => ['nullable', 'string', 'max:255'],
            // Tick "Giao hàng sau" để bỏ qua việc tự động tạo Delivery Note ngay sau khi lưu đơn.
            'deliver_later' => ['sometimes', 'boolean'],
        ];
    }
}
