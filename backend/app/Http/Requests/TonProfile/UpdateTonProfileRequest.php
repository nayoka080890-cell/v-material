<?php

namespace App\Http\Requests\TonProfile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTonProfileRequest extends FormRequest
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
            'name' => [
                'sometimes', 'required', 'string', 'max:255',
                Rule::unique('ton_profiles', 'name')->ignore($this->route('tonProfile')),
            ],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }
}
