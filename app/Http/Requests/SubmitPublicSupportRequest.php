<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SubmitPublicSupportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'category' => ['required', Rule::in(['support', 'safety', 'account_deletion', 'privacy', 'other'])],
            'subject' => ['required', 'string', 'max:160', 'not_regex:/[\r\n]/'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
            'website' => ['nullable', 'max:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('support.validation.name_required'),
            'name.max' => __('support.validation.name_too_long'),
            'email.required' => __('support.validation.email_required'),
            'email.email' => __('support.validation.email_invalid'),
            'category.required' => __('support.validation.category_required'),
            'category.in' => __('support.validation.category_invalid'),
            'subject.required' => __('support.validation.subject_required'),
            'subject.max' => __('support.validation.subject_too_long'),
            'subject.not_regex' => __('support.validation.subject_invalid_characters'),
            'message.required' => __('support.validation.details_required'),
            'message.min' => __('support.validation.message_too_short'),
            'message.max' => __('support.validation.message_too_long'),
            'website.max' => __('support.validation.submission_failed'),
        ];
    }
}
