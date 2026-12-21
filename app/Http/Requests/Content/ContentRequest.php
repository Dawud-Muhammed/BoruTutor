<?php

declare(strict_types=1);

namespace App\Http\Requests\Content;

use App\Enums\AccountCategory;
use App\Services\Access\AccessAudit;
use App\Support\Content\SiteFields;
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
                'brandPage' => 'sometimes|integer|min:1|max:100000',
                'page' => 'sometimes|integer|min:1|max:100000',
            ];
        }

        $version = 'required|integer|min:0|max:2147483646';
        $languages = array_keys(Languages::SUPPORTED);
        if ($this->routeIs('owner.content.review')) {
            return [
                'locale' => ['required', 'string', Rule::in(array_diff($languages, ['en']))],
                'sourceVersion' => $version, 'version' => $version,
                'field' => ['required', 'string', Rule::in(array_keys(SiteFields::translatable()))],
                'operation' => 'required|in:apply,keep,edit',
                'text' => 'present_if:operation,edit|prohibited_unless:operation,edit|nullable|string|max:800',
                'suggestion' => 'required_if:operation,apply|prohibited_unless:operation,apply|nullable|string|max:128',
                'returnTo' => ['required', 'string', Rule::in($languages)],
            ];
        }
        if ($this->routeIs('owner.content.release')) {
            return [
                'versions' => 'required|array:'.implode(',', $languages).'|min:1|max:6',
                'versions.*' => 'required|integer:strict|min:1|max:2147483646',
                'sourceVersion' => $version,
                'brandingVersion' => 'nullable|integer:strict|min:1|max:2147483646',
                'undo' => 'nullable|integer:strict|min:1',
                'confirmed' => 'required|accepted',
                'reason' => ['required', 'string', Rule::in(AccessAudit::REASONS)],
                'returnTo' => ['required', 'string', Rule::in($languages)],
            ];
        }

        $binding = ['sourceVersion' => ($this->route('locale') === 'en' ? 'sometimes' : 'required').'|integer:strict|min:0|max:2147483646'];

        return $binding + ['version' => 'required|integer|min:0|max:2147483646'] + match ($this->route()->getName()) {
            'owner.content.draft' => ['fields' => 'required|array', 'popular' => 'present|array|list|max:3'],
            'owner.content.publish' => ['retain' => 'sometimes|boolean:strict', 'reason' => ['required', 'string', Rule::in(AccessAudit::REASONS)]],
            'owner.content.restore' => ['retain' => 'sometimes|boolean:strict',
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
            foreach ($this->only('version', 'sourceVersion', 'source', 'page', 'brandPage') as $key => $value) {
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
