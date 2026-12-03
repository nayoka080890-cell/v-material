<?php

namespace App\Http\Requests\TonProfile;

use Illuminate\Foundation\Http\FormRequest;

class StoreTonProfileRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255', 'unique:ton_profiles,name'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }
}
