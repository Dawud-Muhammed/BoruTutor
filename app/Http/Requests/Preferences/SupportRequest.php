<?php

declare(strict_types=1);

namespace App\Http\Requests\Preferences;

use App\Support\Localization\FieldMessages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

final class SupportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        abort_unless($this->header('X-Preference-Scope') === (string) $user?->getAuthIdentifier(), 409);

        return $user?->can('manage', $user) === true;
    }

    /** @return array<string, string> */
    public function rules(): array
    {
        return [
            'accommodations' => 'present|array|list|max:20',
            'accommodations.*' => 'required|string|distinct:strict|max:48',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->except(['accommodations', '_token']) !== []) {
                $validator->errors()->add('accommodations', __('support.supportInvalid'));
            }
        });
    }

    protected function failedValidation(Validator $validator): never
    {
        request()->attributes->remove('field_messages');
        throw FieldMessages::failure('accommodations', 'support.supportInvalid');
    }
}
