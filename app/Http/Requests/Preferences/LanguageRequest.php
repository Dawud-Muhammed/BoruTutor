<?php

declare(strict_types=1);

namespace App\Http\Requests\Preferences;

use App\Support\Localization\Languages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class LanguageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() === null || $this->user()->can('manage', $this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'locale' => ['bail', 'required', 'string', Rule::in(array_keys(Languages::SUPPORTED))],
            'id' => 'missing', 'user_id' => 'missing', 'member_id' => 'missing', 'account_id' => 'missing',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['locale.*' => __('validation.locale'), '*.missing' => __('auth.invalid_request')];
    }
}
