<?php

namespace App\Http\Requests\InventoryAdjustment;

use Illuminate\Foundation\Http\FormRequest;

class StoreInventoryAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is already gated by the 'can:manage-inventory-adjustments' middleware.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'inventory_source_id' => ['nullable', 'integer', 'exists:inventory_sources,id'],
            'quantity_change' => ['required', 'numeric'],
            'reason' => ['required', 'string', 'min:3'],
        ];
    }
}
