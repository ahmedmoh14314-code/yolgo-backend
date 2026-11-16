<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\ModerationCase;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation for POST /v1/admin/cases (a moderator OPENS a case). The subject
 * must be an existing user|trip; we verify it exists via the code-level
 * allowlist so a bad target is a clean 422 (not a later integrity error).
 * The route is already gated by auth:admin + abilities:admin.
 */
class StoreModerationCaseRequest extends FormRequest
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
            'subject_type' => ['required', 'string', Rule::in(array_keys(ModerationCase::SUBJECT_TYPES))],
            'subject_id' => ['required', 'integer', 'min:1'],
            'category' => ['required', 'string', Rule::in(ModerationCase::CATEGORIES)],
            'summary' => ['required', 'string', 'min:3', 'max:5000'],
            'source' => ['nullable', 'string', Rule::in(ModerationCase::SOURCES)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $type = $this->input('subject_type');
            $id = $this->input('subject_id');
            $modelClass = is_string($type) ? (ModerationCase::SUBJECT_TYPES[$type] ?? null) : null;

            // A missing/invalid type or id is already flagged by the base rules.
            if ($modelClass === null || ! is_numeric($id)) {
                return;
            }

            if (! $modelClass::query()->whereKey((int) $id)->exists()) {
                $validator->errors()->add('subject_id', __('admin.validation.subject_not_found'));
            }
        });
    }
}
