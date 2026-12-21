<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Concerns\PasswordValidationRules;
use App\Enums\AccountCategory;
use App\Policies\PayoutDestinationPolicy;
use App\Support\Localization\FieldMessages;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\ValidationException;

final class CommercialSettingsRequest extends ProfileRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        $actor = $this->user();
        if (! $actor || (! $this->isMethodSafe() && $this->header('X-Profile-Scope') !== (string) $actor->id)) {
            return false;
        }

        return $this->routeIs('owner.*')
            ? $actor->category === AccountCategory::Owner && $actor->privilegedReady()
            : app(PayoutDestinationPolicy::class)->manage($actor);
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        if ($this->isMethodSafe()) {
            return ['page' => 'sometimes|integer|between:1,100000'];
        }
        $version = ['version' => 'required|integer:strict|between:0,2147483646'];
        if ($this->routeIs('owner.*')) {
            return $version + [
                'terms' => ['bail', 'required', 'string', 'between:30,1500', self::SAFE],
                'confirmed' => 'required|boolean:strict|accepted',
            ];
        }

        return $version + [
            'operation' => 'required|string|in:register,withdraw',
            'phone' => 'bail|prohibited_if:operation,withdraw|required_if:operation,register|nullable|string|max:26',
            'current_password' => $this->currentPasswordRules(),
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        request()->attributes->remove('field_messages');
        $errors = [];
        foreach ($validator->errors()->keys() as $field) {
            $errors[$field] = FieldMessages::text($field, match ($field) {
                'terms' => 'commercial.comInvalidTerms',
                'phone' => 'commercial.comInvalidPhone',
                'current_password' => 'The provided password was incorrect.',
                'version' => 'commercial.comStale',
                default => 'governance.invalidField',
            });
        }
        throw ValidationException::withMessages($errors);
    }
}
