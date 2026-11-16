<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\ModerationCase;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates an in-app report. The subject vocabulary (types + categories) is
 * canonical on {@see ModerationCase} — validate against it, never redefine it.
 */
class StoreReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route middleware (auth:sanctum + not.suspended) owns access.
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'subject_type' => ['required', 'string', Rule::in(array_keys(ModerationCase::SUBJECT_TYPES))],
            'subject_id' => ['required', 'integer', 'min:1'],
            'category' => ['required', 'string', Rule::in(ModerationCase::CATEGORIES)],
            'reason' => ['required', 'string', 'min:1', 'max:2000'],
        ];
    }

    /**
     * Cross-field rules that need a valid type first: the subject must exist,
     * and a user can never report themselves.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $type = (string) $this->input('subject_type');
            $id = (int) $this->input('subject_id');

            $model = ModerationCase::SUBJECT_TYPES[$type] ?? null;
            if ($model !== null && ! $model::query()->whereKey($id)->exists()) {
                $validator->errors()->add('subject_id', __('reports.validation.subject_not_found'));
            }

            if ($type === ModerationCase::SUBJECT_USER && $id === (int) $this->user()?->getKey()) {
                $validator->errors()->add('subject_id', __('reports.validation.self_report'));
            }
        });
    }
}
