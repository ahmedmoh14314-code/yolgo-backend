<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\AdminUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation for POST /v1/admin/admins. The route is already gated by
 * auth:admin + abilities:admin + admin.role:super_admin, so authorization is
 * handled upstream; this only validates the new admin's shape.
 *
 *   - email    : required, unique across admin_users.
 *   - password : required, min 8 chars (matches the admin:create command).
 *   - role     : required, super_admin | moderator.
 *   - is_active : optional; defaults to true in the service when omitted.
 */
class StoreAdminRequest extends FormRequest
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
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('admin_users', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'role' => ['required', Rule::in(AdminUser::ROLES)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
