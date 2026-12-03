<?php

namespace App\Http\Requests\TonProcessing;

use Illuminate\Foundation\Http\FormRequest;

class StoreTonProcessingRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is already gated by the 'can:manage-ton-processing' middleware.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'source_inventory_source_id' => ['required', 'integer', 'exists:inventory_sources,id'],
            // tasks_addition/phase07/task_26.md — nhập liệu mới: độ dài/tấm x số tấm + loại sóng,
            // thay cho output_product_id/quantity_consumed/quantity_produced nhập tay trước đây.
            'length_per_sheet' => ['required', 'numeric', 'gt:0'],
            'sheet_count' => ['required', 'integer', 'min:1'],
            'ton_profile_id' => ['required', 'integer', 'exists:ton_profiles,id'],
            'processed_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
