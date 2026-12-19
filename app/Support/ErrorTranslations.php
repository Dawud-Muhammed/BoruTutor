<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;

final class ErrorTranslations
{
    /** @return list<array{en: string, am: string}> */
    public static function for(?ViewErrorBag $errors): array
    {
        if (! $errors) {
            return [];
        }

        // Laravel flashes rendered strings. Provide both locales for visible errors
        // without revalidating the form or retaining any submitted input.
        $templates = self::templates();
        $translations = [];
        foreach ($errors->getBags() as $bag) {
            foreach ($bag->keys() as $field) {
                $message = $bag->first($field);
                $english = self::replacements($field, $message, 'en');
                $amharic = self::replacements($field, $message, 'am');
                foreach ($templates as $en => $am) {
                    $pair = ['en' => strtr($en, $english), 'am' => strtr($am, $amharic)];
                    if (in_array($message, $pair, true)) {
                        $translations[] = $pair;
                        break;
                    }
                }
            }
        }

        return $translations;
    }

    /** @return array<string,string> */
    private static function templates(): array
    {
        $pairs = Lang::array('*', [], 'am');
        foreach (['auth', 'mobile', 'google', 'validation'] as $group) {
            $english = Arr::dot(Lang::array($group, [], 'en'));
            foreach (Arr::dot(Lang::array($group, [], 'am')) as $key => $translation) {
                if (isset($english[$key])) {
                    $pairs[$english[$key]] = $translation;
                }
            }
        }

        return $pairs;
    }

    /** @return array<string,string> */
    private static function replacements(string $field, string $message, string $locale): array
    {
        $attributes = Lang::get('validation.attributes', [], $locale);
        // Each current template has at most one numeric limit or wait time.
        preg_match('/[0-9]+/', $message, $matches);

        return [
            ':attribute' => $attributes[$field] ?? str_replace('_', ' ', Str::snake($field)),
            ':other' => $attributes['recovery_code'] ?? 'recovery code',
        ] + array_fill_keys([':min', ':max', ':digits', ':seconds'], $matches[0] ?? '');
    }
}
