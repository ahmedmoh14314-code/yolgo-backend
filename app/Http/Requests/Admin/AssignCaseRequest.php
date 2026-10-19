<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation for POST /v1/admin/cases/{id}/assign. `assignee_id` is optional —
 * omitted means assign to the acting admin (self-assign / "claim"). The route is
 * already gated by auth:admin + abilities:admin.
 */
class AssignCaseRequest extends FormRequest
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
            'assignee_id' => ['nullable', 'integer', 'exists:admin_users,id'],
        ];
    }
}
