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
            'kind.required' => __('drivers.validation.photo_kind_required'),
            'kind.in' => __('drivers.validation.photo_kind_in'),
            'photo.required_without' => __('drivers.validation.vehicle_photo_required'),
            'photo.image' => __('drivers.validation.photo_image'),
            'photo.max' => __('drivers.validation.photo_max_size'),
            'photo_base64.required_without' => __('drivers.validation.vehicle_photo_required'),
            'photo_name.required_with' => __('drivers.validation.photo_name_required'),
        ];
    }
}
