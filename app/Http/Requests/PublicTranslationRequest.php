<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Ai\AiAccess;
use App\Services\Translation\PublicPassage;
use App\Support\Localization\Languages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PublicTranslationRequest extends FormRequest
{
    public function authorize(AiAccess $access): bool
    {
        return $access->siteTranslation($this);
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'field' => ['required', 'string', Rule::in(array_keys(PublicPassage::FIELDS[$this->routeIs('work.translation') ? 'work' : 'tutor']))],
            'locale' => ['required', 'string', Rule::in(array_keys(Languages::SUPPORTED))],
            'version' => 'required|integer|min:1|max:2147483647',
        ] + ($this->isMethodSafe() ? [] : ['retry' => 'sometimes|boolean:strict']);
    }

    public function passedValidation(): void
    {
        abort_if(array_diff_key($this->all(), $this->rules()) !== [], 422);
        abort_unless($this->validated('locale') === app()->getLocale(), 409);
    }
}
