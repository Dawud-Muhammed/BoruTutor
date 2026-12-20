<?php

declare(strict_types=1);

namespace App\Http\Requests\Preferences;

use App\Data\DisplayPreferences;
use App\Support\Localization\FieldMessages;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class DisplayPreferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        abort_unless($this->header('X-Preference-Scope') === (string) ($actor?->getAuthIdentifier() ?? 'guest'), 409);

        return $actor === null || $actor->can('manage', $actor);
    }

    /** @return array{preferences: array<array-key, mixed>} */
    public function validationData(): array
    {
        return ['preferences' => $this->all()];
    }

    /** @return array<string, list<Closure>> */
    public function rules(): array
    {
        return ['preferences' => [
            static function (string $attribute, array $changes, Closure $fail): void {
                if (! DisplayPreferences::accepts($changes)) {
                    $fail(FieldMessages::text($attribute, 'common.preferencesError'));
                }
            },
        ]];
    }
}
