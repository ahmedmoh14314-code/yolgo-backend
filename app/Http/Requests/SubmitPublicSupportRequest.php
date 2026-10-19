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
            'name.required' => 'الاسم مطلوب.',
            'name.max' => 'الاسم طويل جداً.',
            'email.required' => 'البريد الإلكتروني مطلوب.',
            'email.email' => 'أدخل بريداً إلكترونياً صحيحاً.',
            'category.required' => 'اختر نوع الطلب.',
            'category.in' => 'نوع الطلب غير صالح.',
            'subject.required' => 'الموضوع مطلوب.',
            'subject.max' => 'الموضوع طويل جداً.',
            'subject.not_regex' => 'الموضوع يحتوي على أحرف غير صالحة.',
            'message.required' => 'اكتب تفاصيل الطلب.',
            'message.min' => 'يرجى إضافة تفاصيل كافية لمساعدتك.',
            'message.max' => 'الرسالة طويلة جداً.',
            'website.max' => 'تعذّر إرسال الطلب.',
        ];
    }
}
