<?php

declare(strict_types=1);

namespace App\Http\Requests\Profiles;

use App\Enums\AccountCategory;
use App\Services\Ai\AiAccess;
use App\Support\Localization\Languages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ProfileWritingRequest extends FormRequest
{
    public function authorize(AiAccess $access): bool
    {
        return $this->user()?->category === AccountCategory::Member && $this->user()->isEligible()
            && AiAccess::loopback($this) && in_array($access->mode(), ['test', 'demo', 'developer'], true)
            && $access->available('assistant');
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'locale' => ['required', 'string', Rule::in(array_keys(Languages::SUPPORTED))],
            'field' => 'required|string|in:headline,bio,request,proposal',
            'selection' => ['required', 'string', match ($this->input('field')) {
                'headline' => 'max:140','request' => 'max:600','proposal' => 'max:500',default => 'max:1200'
            }],
            'requestId' => 'required|string|uuid',
            'consent' => 'required|boolean:strict|accepted',
        ];
    }

    public function passedValidation(): void
    {
        abort_if(array_diff_key($this->all(), $this->rules()) !== [], 422);
        abort_unless($this->validated('locale') === app()->getLocale(), 409);
    }
}
