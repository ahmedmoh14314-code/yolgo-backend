<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Trip;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filter/sort/page validation for GET /v1/admin/trips. The route is already
 * gated by auth:admin + abilities:admin, so authorize() is just true.
 *
 * Smallest-useful v1 filter set: status, driver_id, origin/destination city
 * (exact), is_women_only, departure range, created range, sort whitelist, page.
 * Free-text `q`, has_accepted_riders, area/price filters and aggregate sorting
 * are intentionally DEFERRED (driver_id + exact city cover the operational need;
 * there is no HAVING / aggregate ORDER BY in this slice).
 */
class AdminTripIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in([
                Trip::STATUS_PUBLISHED,
                Trip::STATUS_FULL,
                Trip::STATUS_IN_PROGRESS,
                Trip::STATUS_COMPLETED,
                Trip::STATUS_CANCELLED,
                Trip::STATUS_EXPIRED,
            ])],
            'driver_id' => ['nullable', 'integer', 'min:1'],
            'origin_city' => ['nullable', 'string', 'max:100'],
            'destination_city' => ['nullable', 'string', 'max:100'],
            'is_women_only' => ['nullable', 'boolean'],
            'departure_from' => ['nullable', 'date'],
            'departure_to' => ['nullable', 'date', 'after_or_equal:departure_from'],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date', 'after_or_equal:created_from'],
            // Safe sort whitelist only — no aggregate (seats/requests) sorting.
            'sort' => ['nullable', 'in:departure_at,-departure_at,created_at,-created_at,id,-id'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
