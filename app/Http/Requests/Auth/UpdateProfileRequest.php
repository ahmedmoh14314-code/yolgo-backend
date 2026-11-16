<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * All fields are optional (PATCH semantics). Email/phone uniqueness
     * ignores the caller's own row. The actual email-change orchestration
     * (verified-user rejection, fresh verification link) lives in
     * AuthService::updateProfile.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $userId = $this->user()->id;

        return [
            'first_name' => ['sometimes', 'string', 'max:100'],
            'last_name' => ['sometimes', 'string', 'max:100'],
            'email' => ['sometimes', 'string', 'email', 'max:255', 'unique:users,email,'.$userId],
            'phone' => ['sometimes', 'string', 'regex:/^\+[1-9]\d{7,14}$/', 'unique:users,phone,'.$userId],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.max' => __('auth.validation.first_name_too_long'),
            'last_name.max' => __('auth.validation.last_name_too_long'),
            'email.email' => __('auth.validation.email_invalid'),
            'email.unique' => __('auth.validation.email_taken'),
            'phone.regex' => __('auth.validation.phone_invalid'),
            'phone.unique' => __('auth.validation.phone_taken'),
        ];
    }
}
