<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Filter/sort/page validation for GET /v1/admin/drivers. The route is already
 * gated by auth:admin + abilities:admin, so authorize() is just true.
 *
 * Drivers-only endpoint: `account_type` is intentionally OMITTED (use
 * /v1/admin/users for mixed browsing) — the driver scope is applied in the
 * query service, not chosen by the caller. `email_verified` is also omitted;
 * this slice's smallest-useful filter set is search + has_vehicle +
 * vehicle_archived + created range + sort. Rating / completed-trips filters and
 * aggregate sorts are deferred (no HAVING / aggregate sorting in this slice).
 */
class AdminDriverIndexRequest extends FormRequest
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
            'q' => ['nullable', 'string', 'max:100'],
            // Drivers with / without a (soft-archived or active) vehicle row.
            'has_vehicle' => ['nullable', 'boolean'],
            // true => archived vehicle only, false => active vehicle only.
            'vehicle_archived' => ['nullable', 'boolean'],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date', 'after_or_equal:created_from'],
            // Safe sort whitelist only — no aggregate (rating/trips) sorting.
            'sort' => ['nullable', 'in:created_at,-created_at,id,-id'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
