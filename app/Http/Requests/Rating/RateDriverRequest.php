<?php

declare(strict_types=1);

namespace App\Http\Requests\Rating;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RateDriverRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Coarse check only — the rate-eligibility gates (own booking,
        // accepted, completed, not self) live in RatingService::rate.
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'seat_request_id' => ['required', 'integer', 'exists:seat_requests,id'],
            'rating' => ['required', 'integer', Rule::in([1, 2, 3, 4, 5])],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'seat_request_id.required' => __('ratings.validation.seat_request_required'),
            'seat_request_id.exists' => __('ratings.validation.seat_request_exists'),
            'rating.required' => __('ratings.validation.rating_required'),
            'rating.in' => __('ratings.validation.rating_in'),
            'comment.max' => __('ratings.validation.comment_max'),
        ];
    }
}
