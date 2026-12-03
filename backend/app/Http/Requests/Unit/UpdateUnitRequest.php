<?php

namespace App\Http\Requests\Unit;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is already gated by the 'can:manage-units' middleware.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'sometimes', 'required', 'string', 'max:255',
                Rule::unique('units', 'name')->ignore($this->route('unit')),
            ],
            'symbol' => [
                'sometimes', 'required', 'string', 'max:20',
                Rule::unique('units', 'symbol')->ignore($this->route('unit')),
            ],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }
}
