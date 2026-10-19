<?php

declare(strict_types=1);

namespace App\Http\Requests\Driver;

use App\Models\VehiclePhoto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreVehiclePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Driver-role gate runs HERE (before validation) so a non-driver gets
        // 403 even with an invalid body — preserving this endpoint's original
        // gate-before-validation order (it used inline validation, not a Form
        // Request). DriverProfileService::addVehiclePhoto re-checks the role
        // as defense-in-depth for any non-HTTP caller, plus the vehicle/cap
        // state conflicts.
        return $this->user()?->isDriver() === true;
    }

    /**
     * Accepts the photo via EITHER a multipart 'photo' file OR base64
     * ('photo_base64' + 'photo_name') — same convention as the profile photo.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(VehiclePhoto::KINDS)],
            'photo' => ['required_without:photo_base64', 'file', 'image', 'max:5120'],
            'photo_base64' => ['required_without:photo', 'string'],
            'photo_name' => ['required_with:photo_base64', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kind.required' => 'نوع الصورة مطلوب.',
            'kind.in' => 'نوع الصورة غير صالح.',
            'photo.required_without' => 'صورة السيارة مطلوبة.',
            'photo.image' => 'الملف يجب أن يكون صورة.',
            'photo.max' => 'حجم الصورة يجب ألا يتجاوز 5 ميغابايت.',
            'photo_base64.required_without' => 'صورة السيارة مطلوبة.',
            'photo_name.required_with' => 'اسم الملف مطلوب.',
        ];
    }
}
