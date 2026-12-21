<?php

declare(strict_types=1);

namespace App\Http\Requests\Content;

use App\Enums\AccountCategory;
use App\Support\Content\SiteFields;
use App\Support\Localization\FieldMessages;
use App\Support\Localization\Languages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DraftTranslationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->category === AccountCategory::Owner && $this->user()->privilegedReady();
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        $locales = array_diff(array_keys(Languages::SUPPORTED), ['en']);
        $targets = 'required|array:'.implode(',', $locales).'|min:1|max:'.count($locales);
        $fields = array_keys(SiteFields::translatable());
        $version = 'required|integer:strict|min:1|max:2147483647';

        return [
            'sourceVersion' => $version,
            'targets' => $targets,
            'targets.*' => $version,
            'fields' => $targets,
            'fields.*' => 'required|array|list|min:1|max:'.count($fields),
            'fields.*.*' => ['required', 'string', Rule::in($fields)],
            'confirmed' => 'required|boolean:strict|accepted',
            'retry' => 'sometimes|boolean:strict',
            'terms' => 'sometimes|array|list|max:12',
            'terms.*' => 'required|string|distinct:strict|max:64',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->any()) {
                return;
            }
            $fields = $this->input('fields');
            $targets = $this->input('targets');
            if (array_diff_key($this->all(), $this->rules()) || array_diff_key($fields, $targets) || array_diff_key($targets, $fields)) {
                $validator->errors()->add('form', __('publishing.contentInvalid'));
            }
            foreach ($fields as $list) {
                if (count($list) !== count(array_unique($list))) {
                    $validator->errors()->add('fields', __('publishing.contentInvalid'));
                }
            }
        });
    }

    protected function failedValidation(Validator $validator): never
    {
        throw FieldMessages::failure('form', 'publishing.contentInvalid');
    }
}
