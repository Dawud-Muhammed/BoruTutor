<?php

declare(strict_types=1);

namespace App\Http\Requests\Content;

use App\Enums\AccountCategory;
use App\Services\Access\AccessAudit;
use App\Support\Localization\FieldMessages;
use App\Support\Localization\Languages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->category === AccountCategory::Owner && $this->user()->privilegedReady();
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        if ($this->isMethodSafe()) {
            return [
                'locale' => ['sometimes', 'string', Rule::in(array_keys(Languages::SUPPORTED))],
                'page' => 'sometimes|integer|min:1|max:100000',
            ];
        }

        return ['version' => 'required|integer|min:0|max:2147483646'] + match ($this->route()->getName()) {
            'owner.content.draft' => ['fields' => 'required|array', 'popular' => 'present|array|list|max:3'],
            'owner.content.publish' => ['reason' => ['required', 'string', Rule::in(AccessAudit::REASONS)]],
            'owner.content.restore' => [
                'reason' => ['required', 'string', Rule::in(AccessAudit::REASONS)],
                'source' => 'required|integer|min:1|max:2147483647',
            ],
            default => abort(403),
        };
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff_key($this->except('_token'), $this->rules())) {
                $validator->errors()->add('form', __('publishing.contentInvalid'));
            }
            foreach ($this->only('version', 'source', 'page') as $key => $value) {
                if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
                    $validator->errors()->add($key, __('publishing.contentInvalid'));
                }
            }
        });
    }

    protected function failedValidation(Validator $validator): never
    {
        app(AccessAudit::class)->record($this->user(), 'access.denied', 'content', outcome: 'denied');
        abort_if($this->isMethodSafe(), 422);
        $this->attributes->remove('field_messages');
        throw FieldMessages::failure('form', 'publishing.contentInvalid');
    }
}
