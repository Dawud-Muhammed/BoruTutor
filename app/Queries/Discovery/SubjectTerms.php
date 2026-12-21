<?php

declare(strict_types=1);

namespace App\Queries\Discovery;

use App\Queries\ReferenceData;
use App\Support\Localization\Languages;
use Normalizer;

final class SubjectTerms
{
    public static function clean(string $term): string
    {
        $term = class_exists(Normalizer::class) ? Normalizer::normalize($term, Normalizer::FORM_C) ?: $term : $term;

        return trim((string) preg_replace('/\s+/u', ' ', $term));
    }

    /** Match labels across locales so changing the display language preserves a query.
     * @return list<string>
     */
    public static function subjects(string $term): array
    {
        $needle = mb_strtolower(self::clean($term));
        if ($needle === '') {
            return [];
        }

        $codes = [];
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $labels = Languages::group('support', $locale);
            foreach (ReferenceData::VALUES['subject'] as $code) {
                $name = mb_strtolower(self::clean($labels[$code]));
                if ($name === $needle) {
                    return [$code];
                }
                if (mb_strlen($needle) >= 2 && str_contains($name, $needle)) {
                    $codes[$code] = true;
                }
            }
        }

        return array_keys($codes);
    }
}
