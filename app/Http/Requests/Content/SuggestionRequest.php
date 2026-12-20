<?php

declare(strict_types=1);

namespace App\Http\Requests\Content;

use App\Enums\AccountCategory;
use App\Services\Translation\PublishedPassage;
use App\Support\Localization\Languages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SuggestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->category === AccountCategory::Owner && $this->user()->privilegedReady();
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'locale' => ['required', 'string', Rule::in(array_diff(array_keys(Languages::SUPPORTED), ['en']))],
            'field' => ['required', 'string', Rule::in(PublishedPassage::FIELDS)],
        ] + ($this->isMethodSafe() ? [] : [
            'edition' => 'required|integer:strict|min:1|max:2147483647',
            'retry' => 'sometimes|boolean:strict',
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff_key($this->all(), $this->rules())) {
                $validator->errors()->add('form', __('ai.contentUnavailable'));
            }
        });
    }
}
