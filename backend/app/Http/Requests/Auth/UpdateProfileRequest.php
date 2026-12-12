<?php

namespace App\Http\Requests\Auth;

use App\Models\Market;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'preferred_market' => ['sometimes', 'nullable', 'string', Rule::exists('markets', 'code')->where('is_active', true)],
            'preferred_locale' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(Market::LOCALES))],
        ];
    }
}
