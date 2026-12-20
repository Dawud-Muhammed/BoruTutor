<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use JsonException;

final class DisplayPreferences
{
    public const APPEARANCES = ['system', 'light', 'dark'];

    public const TEXT_SIZES = [100, 125, 150, 175, 200];

    public const READING_DEFAULTS = [
        'appearance' => 'system',
        'textSize' => 100,
        'contrast' => false,
        'reducedMotion' => false,
        'spacing' => false,
        'emphasizeLinks' => false,
        'simplified' => false,
    ];

    public const DEFAULTS = [...self::READING_DEFAULTS, 'calendar' => 'gregorian'];

    public const GUEST_KEY = 'guest_display_preferences';

    /**
     * @param  array<array-key, mixed>  $changes
     *
     * @phpstan-assert-if-true =non-empty-array<string, bool|int|string> $changes
     */
    public static function accepts(array $changes): bool
    {
        foreach ($changes as $key => $value) {
            $valid = match ($key) {
                'appearance' => in_array($value, self::APPEARANCES, true),
                'calendar' => in_array($value, ['gregorian', 'ethiopian'], true),
                'textSize' => in_array($value, self::TEXT_SIZES, true),
                default => array_key_exists($key, self::DEFAULTS) && is_bool($value),
            };
            if (! $valid) {
                return false;
            }
        }

        return $changes !== [];
    }

    /** @return array<string, string|int|bool> */
    public static function member(User $user): array
    {
        $stored = $user->display_preferences ?? [];

        return self::accepts($stored) ? array_replace(self::DEFAULTS, $stored) : self::DEFAULTS;
    }

    /** @return array<string, string|int|bool> */
    public static function guest(Request $request): array
    {
        $stored = $request->session()->get(self::GUEST_KEY);
        if (is_string($stored)) {
            try {
                $values = json_decode(Crypt::decryptString($stored), true, flags: JSON_THROW_ON_ERROR);
                if (is_array($values) && self::accepts($values)) {
                    return array_replace(self::DEFAULTS, $values);
                }
            } catch (DecryptException|JsonException) {
                $request->session()->forget(self::GUEST_KEY);
            }
        }

        // The original theme cookie is a guest-only fallback for existing browsers.
        $theme = $request->cookie('appearance');

        return in_array($theme, self::APPEARANCES, true) ? ['appearance' => $theme] + self::DEFAULTS : self::DEFAULTS;
    }
}
