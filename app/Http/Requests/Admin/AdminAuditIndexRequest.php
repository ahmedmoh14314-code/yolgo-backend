<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Filter/sort/page validation for GET /v1/admin/audit. The route is already
 * gated by auth:admin + abilities:admin; the per-role visibility scope (a
 * moderator sees only their own rows, and their admin_id filter is ignored)
 * is enforced in AdminAuditQueryService, not here.
 */
class AdminAuditIndexRequest extends FormRequest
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
            // Super_admin-only in effect — the service ignores it for moderators.
            'admin_id' => ['nullable', 'integer', 'min:1'],
            'action' => ['nullable', 'string', 'max:100'],
            'target_type' => ['nullable', 'string', 'max:50'],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date', 'after_or_equal:created_from'],
            'sort' => ['nullable', 'in:created_at,-created_at,id,-id'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
