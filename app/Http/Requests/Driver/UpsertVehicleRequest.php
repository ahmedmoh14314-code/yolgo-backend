<?php

declare(strict_types=1);

namespace App\Http\Requests\Driver;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpsertVehicleRequest extends FormRequest
{
    /**
     * Server-side allowlist of vehicle feature codes. The mobile app
     * maps these codes to localized labels (src/i18n/ar.ts). Adding a
     * feature here is the ONLY place it needs to be added on the
     * backend — storage is a JSON array on `vehicles.features`.
     */
    public const ALLOWED_FEATURES = [
        'ac',
        'smoking_allowed',
        'pets_allowed',
        'luggage_large',
        'music_allowed',
        'women_only',
        // Offered by the driver-onboarding vehicle form on mobile since it
        // shipped, but absent here — so the client had to strip both keys
        // before sending to avoid a 422. The driver saw the chips light up
        // and the choice was silently discarded. Adding them here is what
        // lets the client stop dropping them.
        'wifi',
        'usb_charger',
    ];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        $currentYear = (int) date('Y');

        return [
            'make' => ['required', 'string', 'min:1', 'max:100'],
            'model' => ['required', 'string', 'min:1', 'max:100'],
            'color' => ['required', 'string', 'min:1', 'max:50'],
            'plate_number' => ['nullable', 'string', 'max:20'],
            'seat_count' => ['required', 'integer', 'min:1', 'max:8'],
            'year' => ['nullable', 'integer', 'min:1990', 'max:'.($currentYear + 1)],
            'features' => ['sometimes', 'array', 'max:'.count(self::ALLOWED_FEATURES)],
            'features.*' => ['string', Rule::in(self::ALLOWED_FEATURES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'make.required' => __('drivers.validation.make_required'),
            'model.required' => __('drivers.validation.model_required'),
            'color.required' => __('drivers.validation.color_required'),
            'seat_count.required' => __('drivers.validation.seat_count_required'),
            'seat_count.min' => __('drivers.validation.seat_count_min'),
            'seat_count.max' => __('drivers.validation.seat_count_max'),
            'year.min' => __('drivers.validation.year_min'),
            'features.array' => __('drivers.validation.features_array'),
            'features.*.in' => __('drivers.validation.features_in'),
        ];
    }
}
