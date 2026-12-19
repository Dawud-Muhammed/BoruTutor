<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class MobileNumber
{
    public static function normalize(string $value): ?string
    {
        if (! preg_match('/\A(?:(?:\+|00)?251[ -]?|0)?([79](?:[ -]?[0-9]){8})\z/', trim($value, ' '), $matches)) {
            return null;
        }

        return '+251'.str_replace([' ', '-'], '', $matches[1]);
    }

    public static function requireCanonical(string $mobile): string
    {
        return self::normalize($mobile) ?? throw ValidationException::withMessages(['mobile' => __('mobile.invalid')]);
    }

    public static function mask(string $mobile): string
    {
        return '+251 ••• •• '.substr($mobile, -4);
    }
}
