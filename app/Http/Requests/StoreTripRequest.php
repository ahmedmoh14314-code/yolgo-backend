<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Exceptions\DriverNotEligibleException;
use App\Models\Trip;
use App\Services\Driver\DriverEligibilityService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreTripRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->user() === null) {
            return false;
        }

        // Runs BEFORE rules() so ineligible users get a clean 403
        // instead of a misleading 422 from seat-count validation.
        $result = app(DriverEligibilityService::class)->check($this->user());
        if (! $result['can_publish']) {
            throw new DriverNotEligibleException;
        }

        return true;
    }

    /**
     * @return array<string, array<int, string>|string>
     */
    public function rules(): array
    {
        $maxSeats = $this->user()->vehicle?->seat_count ?? 0;

        return [
            'origin_city' => ['required', 'string', 'max:100'],
            'origin_area' => ['required', 'string', 'max:100'],
            'destination_city' => ['required', 'string', 'max:100'],
            'destination_area' => ['required', 'string', 'max:100'],
            'departure_at' => ['required', 'date', 'after:now'],
            'available_seats' => ['required', 'integer', 'min:1', 'max:'.$maxSeats],
            'price' => ['required', 'integer', 'min:1', 'max:10000000'],
            'currency' => ['sometimes', 'string', Rule::in(Trip::CURRENCIES)],
            'notes' => ['nullable', 'string', 'max:500'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', Rule::in([
                'air_conditioning', 'no_smoking', 'luggage_space',
                'wifi', 'usb_charger', 'pets_allowed',
            ])],
            'is_women_only' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'origin_city.required' => 'مدينة الانطلاق مطلوبة.',
            'origin_area.required' => 'منطقة الانطلاق مطلوبة.',
            'destination_city.required' => 'مدينة الوصول مطلوبة.',
            'destination_area.required' => 'منطقة الوصول مطلوبة.',
            'departure_at.required' => 'وقت المغادرة مطلوب.',
            'departure_at.after' => 'وقت المغادرة يجب أن يكون في المستقبل.',
            'available_seats.required' => 'عدد المقاعد المتاحة مطلوب.',
            'available_seats.min' => 'عدد المقاعد يجب أن يكون 1 على الأقل.',
            'available_seats.max' => 'عدد المقاعد لا يمكن أن يتجاوز سعة المركبة.',
            'price.required' => 'السعر مطلوب.',
            'price.min' => 'السعر يجب أن يكون 1 على الأقل.',
            'price.max' => 'السعر يتجاوز الحد الأقصى المسموح.',
            'currency.in' => 'العملة غير مدعومة.',
            'notes.max' => 'الملاحظات لا يمكن أن تتجاوز 500 حرف.',
        ];
    }
}
