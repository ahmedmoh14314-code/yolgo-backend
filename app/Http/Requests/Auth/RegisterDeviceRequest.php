<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Models\DeviceToken;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'min:10', 'max:255'],
            'platform' => [
                'required',
                Rule::in([DeviceToken::PLATFORM_IOS, DeviceToken::PLATFORM_ANDROID]),
            ],
            'app_version' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'token.required' => __('auth.validation.device_token_required'),
            'platform.required' => __('auth.validation.platform_required'),
            'platform.in' => __('auth.validation.platform_in'),
        ];
    }
}
