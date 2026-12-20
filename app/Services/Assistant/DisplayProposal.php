<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Data\DisplayPreferences;
use App\Exceptions\AiFailure;
use App\Models\User;

final class DisplayProposal
{
    public const OPTIONS = [...DisplayPreferences::APPEARANCES, 'larger', 'contrast', 'reducedMotion', 'resetPreferences'];

    public static function resolve(User $member, string $option): ?string
    {
        if ($option !== 'larger') {
            return $option;
        }
        $current = DisplayPreferences::member($member)['textSize'];
        foreach (DisplayPreferences::TEXT_SIZES as $size) {
            if ($size > $current) {
                return 'text'.$size;
            }
        }

        return null;
    }

    /** @return array<string,bool|int|string> */
    public static function changes(?string $target): array
    {
        return match ($target) {
            'system', 'light', 'dark' => ['appearance' => $target],
            'text125', 'text150', 'text175', 'text200' => ['textSize' => (int) substr($target, 4)],
            'contrast', 'reducedMotion' => [$target => true],
            'resetPreferences' => DisplayPreferences::READING_DEFAULTS,
            default => throw new AiFailure('invalid'),
        };
    }

    public static function receipt(string $target, string $locale): string
    {
        $changes = self::changes($target);
        if (in_array($target, DisplayPreferences::APPEARANCES, true)) {
            return __('common.themeChanged', ['theme' => __('common.'.$target, [], $locale)], $locale);
        }

        $label = str_starts_with($target, 'text') ? __('common.textSize', [], $locale).' '.$changes['textSize'].'%' : __('common.'.$target, [], $locale);

        return $label.' · '.__('common.preferencesSaved', [], $locale);
    }
}
