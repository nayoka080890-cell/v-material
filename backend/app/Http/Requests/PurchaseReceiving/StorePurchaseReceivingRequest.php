<?php

namespace App\Http\Requests\PurchaseReceiving;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseReceivingRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is already gated by the 'can:manage-purchase-receivings' middleware.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'purchase_order_id' => ['required', 'integer', 'exists:purchase_orders,id'],
            'received_date' => ['required', 'date'],
            'prepaid_amount' => ['nullable', 'numeric', 'gte:0'],
            'payment_due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'integer', 'exists:purchase_order_items,id'],
            'items.*.actual_price' => ['required', 'numeric', 'gte:0'],
            // Standard products / Ván (số tấm) supply this directly; Tôn/Sắt derive it from coils/bundles below.
            'items.*.received_quantity' => ['nullable', 'numeric', 'gt:0'],
            'items.*.coils' => ['nullable', 'array'],
            'items.*.coils.*.original_length' => ['required', 'numeric', 'gt:0'],
            'items.*.coils.*.original_weight' => ['required', 'numeric', 'gt:0'],
            'items.*.bundles' => ['nullable', 'array'],
            'items.*.bundles.*.bar_count' => ['required', 'numeric', 'gt:0'],
            'items.*.bundles.*.weight' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
