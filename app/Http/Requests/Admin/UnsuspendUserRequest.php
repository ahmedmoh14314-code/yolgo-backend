<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation for POST /v1/admin/users/{id}/unsuspend. An optional reason is
 * recorded in the audit trail (e.g. "appeal granted"). The route is already
 * gated by auth:admin + abilities:admin.
 */
class UnsuspendUserRequest extends FormRequest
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
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
