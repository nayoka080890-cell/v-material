<?php

namespace App\Http\Requests\SupplierPayment;

use Illuminate\Foundation\Http\FormRequest;

class StoreSupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is already gated by the 'can:manage-supplier-payments' middleware.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_date' => ['required', 'date'],
            'method' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            // Task 21 / overview §45.1: nhân viên có thể chọn PO (đặt cọc, chưa nhận hàng) hoặc Receiving
            // (đã nhận hàng) để phân bổ. Đúng 1 trong 2 cho mỗi dòng — kiểm tra chi tiết (thuộc đúng supplier,
            // không vượt công nợ còn lại) xử lý trong SupplierPaymentController vì cần tra cứu dữ liệu hiện tại.
            'allocations' => ['sometimes', 'array'],
            'allocations.*.purchase_order_id' => ['nullable', 'integer', 'exists:purchase_orders,id'],
            'allocations.*.purchase_receiving_id' => ['nullable', 'integer', 'exists:purchase_receivings,id'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            foreach ($this->input('allocations', []) as $index => $alloc) {
                $hasPo = ! empty($alloc['purchase_order_id']);
                $hasReceiving = ! empty($alloc['purchase_receiving_id']);

                if ($hasPo === $hasReceiving) {
                    $validator->errors()->add(
                        "allocations.{$index}",
                        'Mỗi dòng phân bổ phải chọn đúng 1 trong 2: đơn đặt hàng hoặc phiếu nhận hàng.'
                    );
                }
            }
        });
    }
}
