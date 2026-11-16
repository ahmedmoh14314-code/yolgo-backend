<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Exceptions\DriverNotEligibleException;
use App\Models\Trip;
use App\Services\Driver\DriverEligibilityService;
use App\Support\Geo\TurkeyProvinces;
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
            // Stable province ids from resources/data/turkey-provinces.json.
            'origin_city' => ['required', 'string', Rule::in(TurkeyProvinces::ids())],
            'origin_area' => ['required', 'string', 'max:100'],
            'destination_city' => ['required', 'string', Rule::in(TurkeyProvinces::ids()), 'different:origin_city'],
            'destination_area' => ['required', 'string', 'max:100'],
            'departure_at' => ['required', 'date', 'after:now'],
            'available_seats' => ['required', 'integer', 'min:1', 'max:'.$maxSeats],
            'price' => ['required', 'integer', 'min:1', 'max:'.Trip::PRICE_MAX],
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
            'origin_city.required' => __('trips.validation.origin_city_required'),
            'origin_area.required' => __('trips.validation.origin_area_required'),
            'destination_city.required' => __('trips.validation.destination_city_required'),
            'origin_city.in' => __('trips.validation.city_unknown'),
            'destination_city.in' => __('trips.validation.city_unknown'),
            'destination_city.different' => __('trips.validation.same_city'),
            'destination_area.required' => __('trips.validation.destination_area_required'),
            'departure_at.required' => __('trips.validation.departure_at_required'),
            'departure_at.after' => __('trips.validation.departure_at_future'),
            'available_seats.required' => __('trips.validation.available_seats_required'),
            'available_seats.min' => __('trips.validation.available_seats_min'),
            'available_seats.max' => __('trips.validation.available_seats_capacity'),
            'price.required' => __('trips.validation.price_required'),
            'price.min' => __('trips.validation.price_min'),
            'price.max' => __('trips.validation.price_max'),
            'currency.in' => __('trips.validation.currency_unsupported'),
            'notes.max' => __('trips.validation.notes_max'),
        ];
    }
}
