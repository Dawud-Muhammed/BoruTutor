<?php

declare(strict_types=1);

namespace App\Support\Localization;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

final class FieldMessages
{
    /** @param array<string, int|float> $parameters */
    public static function failure(string $field, string $key, array $parameters = []): ValidationException
    {
        return ValidationException::withMessages([$field => self::text($field, $key, $parameters)]);
    }

    /** @param array<string, int|float> $parameters */
    public static function text(string $field, string $key, array $parameters = []): string
    {
        self::remember($field, $key, $parameters);

        return __($key, $parameters);
    }

    /** @param array<string, int|float> $parameters */
    public static function remember(string $field, string $key, array $parameters = []): void
    {
        $request = request();
        if (! $request->hasSession() || $request->expectsJson()) {
            return;
        }
        $issues = $request->attributes->get('field_messages', []);
        // Inertia displays the first message for each field. Keep the same order.
        $issues[$field] ??= ['key' => $key, 'parameters' => $parameters];
        $request->attributes->set('field_messages', $issues);
    }

    public static function flash(Request $request): void
    {
        $session = $request->session();
        $errors = $session->get('errors');
        if (! $errors instanceof ViewErrorBag || ! in_array('errors', $session->get('_flash.new', []), true)) {
            return;
        }
        $issues = $request->attributes->get('field_messages', []);
        foreach ($errors->getBags() as $bag) {
            foreach ($bag->keys() as $field) {
                $issues[$field] ??= ['key' => self::fortify($request, $field), 'parameters' => []];
            }
        }
        $session->flash('field_messages', $issues);
    }

    private static function fortify(Request $request, string $field): string
    {
        return match (true) {
            $request->routeIs('login.store') => 'auth.failed',
            $request->routeIs('password.confirm.store') => 'The provided password was incorrect.',
            $field === 'recovery_code' => 'The provided two factor recovery code was invalid.',
            $field === 'code' => 'The provided two factor authentication code was invalid.',
            default => 'validation.invalid',
        };
    }

    /**
     * @param  array<string, array{key:string, parameters:array<string,int|float>}>  $issues
     * @return array<string, array<string, string>>
     */
    public static function render(array $issues): array
    {
        $translations = [];
        foreach ($issues as $field => $issue) {
            $translations[$field] = self::variants($issue['key'], $field, $issue['parameters']);
        }

        return $translations;
    }

    /**
     * @param  array<string,int|float>  $parameters
     * @return array<string, string>
     */
    public static function variants(string $key, ?string $field = null, array $parameters = []): array
    {
        $result = [];
        foreach (Languages::SUPPORTED as $locale => $_) {
            $values = $parameters;
            if ($field !== null && str_starts_with($key, 'validation.')) {
                $attributes = Lang::array('validation.attributes', [], $locale);
                $values['attribute'] = $attributes[$field] ?? $attributes['code'];
            }
            $result[$locale] = __($key, $values, $locale);
        }

        return $result;
    }
}
