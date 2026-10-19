<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\ModerationCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filter/sort/page validation for GET /v1/admin/cases. The route is already
 * gated by auth:admin + abilities:admin, so authorize() is just true.
 */
class AdminModerationCaseIndexRequest extends FormRequest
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
            'status' => ['nullable', Rule::in(ModerationCase::STATUSES)],
            'category' => ['nullable', Rule::in(ModerationCase::CATEGORIES)],
            'source' => ['nullable', Rule::in(ModerationCase::SOURCES)],
            'subject_type' => ['nullable', Rule::in(array_keys(ModerationCase::SUBJECT_TYPES))],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date', 'after_or_equal:created_from'],
            // Safe sort whitelist only.
            'sort' => ['nullable', 'in:created_at,-created_at,id,-id'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
