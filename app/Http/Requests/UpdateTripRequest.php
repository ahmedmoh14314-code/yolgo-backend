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
            'price' => ['sometimes', 'integer', 'min:1', 'max:99999999'],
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
            'price.integer' => 'السعر يجب أن يكون رقماً صحيحاً.',
            'price.min' => 'السعر يجب أن يكون أكبر من صفر.',
            'currency.in' => 'العملة غير مدعومة.',
            'available_seats.integer' => 'عدد المقاعد يجب أن يكون رقماً صحيحاً.',
            'available_seats.min' => 'عدد المقاعد يجب أن يكون 1 على الأقل.',
            'available_seats.max' => 'عدد المقاعد لا يمكن أن يتجاوز 10.',
            'departure_at.date' => 'صيغة التاريخ غير صحيحة.',
            'departure_at.after' => 'موعد الانطلاق يجب أن يكون في المستقبل.',
            'notes.max' => 'الملاحظات لا يمكن أن تتجاوز 500 حرف.',
        ];
    }
}
