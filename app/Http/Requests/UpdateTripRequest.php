<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Trip;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateTripRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * All fields are optional — a PATCH may target a single field.
     * Each field, when present, is validated independently.
     *
     * @return array<string, array<int, string|callable>>
     */
    public function rules(): array
    {
        return [
            'price' => ['sometimes', 'integer', 'min:1', 'max:'.Trip::PRICE_MAX],
            'currency' => ['sometimes', 'string', Rule::in(Trip::CURRENCIES)],
            'available_seats' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'departure_at' => ['sometimes', 'date', 'after:now'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
            'features' => ['sometimes', 'nullable', 'array'],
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
            'price.integer' => __('trips.validation.price_integer'),
            'price.min' => __('trips.validation.price_positive'),
            'currency.in' => __('trips.validation.currency_unsupported'),
            'available_seats.integer' => __('trips.validation.available_seats_integer'),
            'available_seats.min' => __('trips.validation.available_seats_min'),
            'available_seats.max' => __('trips.validation.available_seats_max'),
            'departure_at.date' => __('trips.validation.departure_at_date'),
            'departure_at.after' => __('trips.validation.departure_at_future'),
            'notes.max' => __('trips.validation.notes_max'),
        ];
    }
}
