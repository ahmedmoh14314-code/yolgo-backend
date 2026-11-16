<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Services\Auth\AccountTypeSwitchService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

final class SwitchAccountTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is auth:sanctum gated; the user may only switch their own
        // account_type (the service always operates on $request->user()).
        return true;
    }

    /**
     * @return array<string, array<int, string|In>>
     */
    public function rules(): array
    {
        return [
            'account_type' => ['required', 'string', Rule::in([
                AccountTypeSwitchService::TYPE_RIDER,
                AccountTypeSwitchService::TYPE_DRIVER,
            ])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_type.required' => __('auth.validation.account_type_required'),
            'account_type.in' => __('auth.validation.account_type_in'),
        ];
    }
}
