<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation for POST /v1/admin/users/{id}/suspend. The route is already gated
 * by auth:admin + abilities:admin; the temporary-vs-permanent ROLE rule
 * (moderators may not permanent-suspend) is enforced in SuspendUserService,
 * not here, because it depends on the acting admin's role.
 *
 *   - reason : required, the typed operator reason (admin-visible).
 *   - until  : optional. Omitted/null = PERMANENT; a future datetime =
 *              temporary suspension that auto-lifts when it passes.
 *   - note   : optional internal-only detail (never exposed to mobile).
 */
class SuspendUserRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'until' => ['nullable', 'date', 'after:now'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
