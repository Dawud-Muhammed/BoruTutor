<?php

declare(strict_types=1);

namespace App\Support\Localization;

use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

final class LocalizedValidator extends Validator
{
    // Laravel's Password rule runs a nested validator. Record its actual failing
    // rule before Laravel flattens the failure into a localized string.
    /** @param array<array-key, mixed> $parameters */
    public function addFailure($attribute, $rule, $parameters = [])
    {
        parent::addFailure($attribute, $rule, $parameters);

        $name = Str::snake($rule);
        $key = match (true) {
            $attribute === 'mobile' && $name === 'required' => 'auth.mobile',
            $attribute === 'google_ticket' => 'google.expired',
            $name === 'missing' => 'auth.invalid_request',
            $attribute === 'locale' => 'validation.locale',
            in_array($name, ['min', 'max'], true) => "validation.$name.string",
            default => 'validation.'.$name,
        };
        $values = in_array($name, ['min', 'max', 'digits'], true) ? [$name => (int) $parameters[0]] : [];
        FieldMessages::remember($attribute, $key, $values);
    }
}
