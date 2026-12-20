<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Support\Localization\FieldMessages;
use Closure;
use Illuminate\Validation\Rules\Password;

trait PasswordValidationRules
{
    /** @return list<string|Password|Closure> */
    protected function passwordRules(): array
    {
        return ['bail', 'required', 'string', 'confirmed', static function (string $attribute, string $value, Closure $fail): void {
            if (strlen($value) > PasswordPolicy::BYTE_LIMIT || str_contains($value, "\0")) {
                $fail(FieldMessages::text($attribute, 'auth.password_length'));
            }
        }, Password::default()];
    }

    /** @return list<string> */
    protected function currentPasswordRules(): array
    {
        return ['bail', 'required', 'string', 'max:1024', 'current_password'];
    }
}
