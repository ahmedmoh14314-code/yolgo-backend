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
            'first_name.max' => 'الاسم الأول طويل جداً.',
            'last_name.max' => 'اسم العائلة طويل جداً.',
            'email.email' => 'البريد الإلكتروني غير صالح.',
            'email.unique' => 'البريد الإلكتروني مستخدم بالفعل.',
            'phone.regex' => 'رقم الهاتف غير صالح.',
            'phone.unique' => 'رقم الهاتف مستخدم بالفعل.',
        ];
    }
}
