<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\AccountCategory;
use App\Support\Localization\FieldMessages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class ProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();

        return $actor?->category === AccountCategory::Member && $actor->isEligible()
            && $this->header('X-Profile-Scope') === (string) $actor->id;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return ['version' => 'required|integer:strict|min:0|max:2147483646'] + match ($this->route()?->getName()) {
            'profile.save' => [
                'display_name' => ['present', 'nullable', 'string', 'min:2', 'max:80', self::SAFE],
                'introduction' => ['present', 'nullable', 'string', 'min:10', 'max:400', self::SAFE],
            ],
            'profile.publish' => ['published' => 'required|boolean:strict'],
            'profile.portrait' => ['revision' => 'present|nullable|integer:strict|min:1'],
            default => [],
        };
    }

    // Reject markup, embedded contact details and common precise location formats.
    protected const SAFE = 'not_regex:~[<>@\x00-\x08\x0B\x0C\x0E-\x1F]|\p{Cf}|https?://|www\.|(?:\p{N}[\s().+-]*){9,}|[+-]?\d{1,3}\.\d{3,}\s*[,; ]\s*[+-]?\d{1,3}\.\d{3,}|\b(?:address|GPS|house number|house no|street address)\s*[:#\d]|መኖሪያ አድራሻ~iu';

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $v): void {
            if (array_diff_key($this->except('_token'), $this->rules())) {
                $v->errors()->add('form', 'invalid');
            }
        }];
    }

    protected function failedValidation(Validator $validator): never
    {
        request()->attributes->remove('field_messages');
        $errors = [];
        foreach ($validator->failed() as $field => $rules) {
            $key = match (true) {
                isset($rules['NotRegex']) => 'vPrivacy',
                $field === 'rate' || $field === 'unit' => 'vRate',
                str_starts_with($field, 'availability') => 'vPeriod',
                $field === 'version' || $field === 'revision' => 'vStale',
                isset($rules['DateFormat']) || isset($rules['BeforeOrEqual']) || isset($rules['AfterOrEqual']) => 'vDates',
                $field === 'feedback' => 'vFeedback',
                default => 'vField',
            };
            $errors[$field] = FieldMessages::text($field, 'verification.'.$key);
        }
        foreach ($validator->errors()->keys() as $field) {
            $errors[$field] ??= FieldMessages::text($field, 'verification.vField');
        }
        throw ValidationException::withMessages($errors);
    }
}
