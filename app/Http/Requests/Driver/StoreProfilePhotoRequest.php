<?php

declare(strict_types=1);

namespace App\Http\Requests\Driver;

use Illuminate\Foundation\Http\FormRequest;

final class StoreProfilePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Accepts the photo via EITHER:
     *   - multipart file field 'photo'           (canonical transport)
     *   - base64 JSON fields 'photo_base64' + 'photo_name'  (dev fallback)
     *
     * The base64 path exists because React Native's OkHttp sends
     * multipart bodies with chunked transfer encoding, which PHP's
     * built-in dev server (`artisan serve`) rejects at the HTTP parsing
     * layer. Curl, nginx+php-fpm, and other clients keep using multipart.
     *
     * @return array<string, array<int, string>|string>
     */
    public function rules(): array
    {
        return [
            'photo' => [
                'required_without:photo_base64',
                'image',
                'mimes:jpeg,png,webp',
                'max:5120',
            ],
            'photo_base64' => [
                'required_without:photo',
                'string',
            ],
            'photo_name' => [
                'required_with:photo_base64',
                'string',
                'max:255',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.required_without' => 'الصورة مطلوبة.',
            'photo.image' => 'الملف يجب أن يكون صورة.',
            'photo.mimes' => 'يجب أن تكون الصورة بصيغة jpeg أو png أو webp.',
            'photo.max' => 'حجم الصورة لا يجب أن يتجاوز 5 ميغابايت.',
            'photo_base64.required_without' => 'الصورة مطلوبة.',
            'photo_base64.string' => 'صيغة الصورة غير صالحة.',
            'photo_name.required_with' => 'اسم الملف مطلوب.',
        ];
    }
}
