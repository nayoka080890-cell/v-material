<?php

namespace App\Http\Requests\CustomerPayment;

use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is already gated by the 'can:manage-customer-payments' middleware.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_date' => ['required', 'date'],
            'method' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            // Task 20: tùy chọn — nhân viên có thể chọn order để phân bổ. Phần còn lại (hoặc toàn bộ nếu bỏ
            // trống) sẽ được tự động phân bổ theo thứ tự nợ cũ nhất trước (BR-017), xử lý trong controller
            // vì cần đối chiếu với công nợ hiện tại của từng order.
            'allocations' => ['sometimes', 'array'],
            'allocations.*.sales_order_id' => ['required', 'integer', 'exists:sales_orders,id'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
