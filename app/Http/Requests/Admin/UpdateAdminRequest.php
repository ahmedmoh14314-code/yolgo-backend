<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\AdminUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation for PATCH /v1/admin/admins/{id}. Only the role and the active
 * flag are mutable here (no email/password change in this slice). Both are
 * `sometimes` so a partial update is valid. The self-protection rule (an admin
 * may not demote or disable themselves) depends on the acting admin's identity
 * and is enforced in AdminManagementService, not here.
 */
class UpdateAdminRequest extends FormRequest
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
            'role' => ['sometimes', Rule::in(AdminUser::ROLES)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
