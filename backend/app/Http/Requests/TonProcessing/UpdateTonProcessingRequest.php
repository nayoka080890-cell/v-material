<?php

namespace App\Http\Requests\TonProcessing;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTonProcessingRequest extends FormRequest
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
            // tasks_addition/phase07/task_27.md — "Sửa" = Hủy bản ghi cũ + Tạo lại bản ghi mới với
            // thông số mới, nên nhận đúng các field nhập liệu như Task 26.
            'source_inventory_source_id' => ['required', 'integer', 'exists:inventory_sources,id'],
            'length_per_sheet' => ['required', 'numeric', 'gt:0'],
            'sheet_count' => ['required', 'integer', 'min:1'],
            'ton_profile_id' => ['required', 'integer', 'exists:ton_profiles,id'],
            'processed_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            // Lý do sửa — dùng cho AuditLogger, không bắt buộc.
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
