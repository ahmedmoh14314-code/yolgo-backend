<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Filter/sort/page validation for GET /v1/admin/users. The route is already
 * gated by auth:admin + abilities:admin, so authorize() is just true.
 *
 * Slice 1A intentionally exposes ONLY these filters (no per_page, no
 * phone_verified, no status) — see the admin Phase 2 plan.
 */
class AdminUserIndexRequest extends FormRequest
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
            'account_type' => ['nullable', 'in:rider,driver'],
            'email_verified' => ['nullable', 'boolean'],
            // Currently-suspended filter (active suspensions only — see service).
            'suspended' => ['nullable', 'boolean'],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date', 'after_or_equal:created_from'],
            // Safe sort whitelist only — the derived full_name is NOT sortable.
            'sort' => ['nullable', 'in:created_at,-created_at,id,-id'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
