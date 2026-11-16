<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

final class GoogleAuthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        // Google ID tokens are compact JWTs (~1–2 KB); 5000 is a safe ceiling
        // that blocks absurd payloads without rejecting legitimate tokens.
        return [
            'id_token' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_token.required' => __('auth.validation.google_token_required'),
            'id_token.string' => __('auth.validation.google_token_invalid'),
        ];
    }
}
