<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Support\Phone\TurkishPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>|string>
     */
    /**
     * Normalize common Turkish phone shapes to E.164 before validation, so
     * the uniqueness check sees one canonical form.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('phone') && is_string($this->input('phone'))) {
            $this->merge(['phone' => TurkishPhone::normalize($this->input('phone'))]);
        }
    }

    public function rules(): array
    {
        return [
            'account_type' => ['required', 'string', Rule::in(['rider', 'driver'])],
            'first_name' => ['required', 'string', 'min:1', 'max:100'],
            'last_name' => ['required', 'string', 'min:1', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            // Turkish mobile in E.164 (+905XXXXXXXXX), normalized from common
            // local formats in prepareForValidation().
            'phone' => [
                'required',
                'string',
                'regex:'.TurkishPhone::E164_PATTERN,
                'unique:users,phone',
            ],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_type.required' => __('auth.validation.account_type_required'),
            'account_type.in' => __('auth.validation.account_type_in'),
            'first_name.required' => __('auth.validation.first_name_required'),
            'last_name.required' => __('auth.validation.last_name_required'),
            'email.required' => __('auth.validation.email_required'),
            'email.email' => __('auth.validation.email_invalid'),
            'email.unique' => __('auth.validation.email_taken'),
            'phone.required' => __('auth.validation.phone_required'),
            'phone.regex' => __('auth.validation.phone_international'),
            'phone.unique' => __('auth.validation.phone_taken'),
            'password.required' => __('auth.validation.password_required'),
            'password.min' => __('auth.validation.password_min'),
            'password.confirmed' => __('auth.validation.password_confirmed'),
        ];
    }
}
