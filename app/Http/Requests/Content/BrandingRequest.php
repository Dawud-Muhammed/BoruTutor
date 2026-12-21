<?php

declare(strict_types=1);

namespace App\Http\Requests\Content;

use App\Models\Media;
use App\Services\Access\AccessAudit;
use App\Support\Content\BrandAssets;
use App\Support\Localization\FieldMessages;
use App\Support\Localization\Languages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class BrandingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageBranding', Media::class) === true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        $rules = [
            'version' => 'required|integer|min:0|max:2147483646',
            'locale' => ['sometimes', 'string', Rule::in(array_keys(Languages::SUPPORTED))],
        ];
        if ($this->routeIs('owner.branding.draft')) {
            return $rules + [
                'slot' => ['required', 'string', Rule::in(array_keys(BrandAssets::SLOTS))],
                'asset' => 'required|file|max:2048',
                'zoom' => 'sometimes|integer|between:100,400',
                'x' => 'sometimes|integer|between:-100,100',
                'y' => 'sometimes|integer|between:-100,100',
            ];
        }
        if ($this->routeIs('owner.branding.restore')) {
            $rules['source'] = 'required|integer|min:0|max:2147483647';
        }

        return $rules + ['reason' => ['required', 'string', Rule::in(AccessAudit::REASONS)]];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff_key($this->except('_token'), $this->rules())) {
                $validator->errors()->add('brand', __('branding.brandInvalid'));
            }
            foreach ($this->only('version', 'source', 'zoom', 'x', 'y') as $field => $value) {
                if (! is_int($value) && ! (is_string($value) && preg_match('/^-?[0-9]+$/D', $value))) {
                    $validator->errors()->add($field, __('branding.brandInvalid'));
                }
            }
        });
    }

    protected function failedValidation(Validator $validator): never
    {
        $this->attributes->remove('field_messages');
        throw FieldMessages::failure('brand', 'branding.brandInvalid');
    }
}
