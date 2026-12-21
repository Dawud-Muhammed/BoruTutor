<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\PublicContentRevision;
use App\Support\Localization\Languages;

final class PublishedContent
{
    /** @return array{locale:string, revision:int, fields:array<string,string>, popular:list<string>} */
    public function forLocale(string $locale): array
    {
        $locale = Languages::valid($locale) ?? Languages::DEFAULT;
        $published = PublicContentRevision::query()->whereNotNull('published_at')
            ->whereIn('locale', [$locale, Languages::DEFAULT])
            ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locale])
            ->orderByDesc('version')->first();

        // The bundled initial release is safe on a migrated, not yet seeded installation.
        return $published?->content() ?? [
            'locale' => Languages::DEFAULT, 'revision' => 0, 'fields' => self::initial(Languages::DEFAULT),
            'popular' => self::POPULAR,
        ];
    }

    public const POPULAR = ['subjectMath', 'subjectEnglish', 'subjectPhysics'];

    /** @return array<string,string> */
    public static function initial(string $locale): array
    {
        abort_unless(Languages::valid($locale) !== null, 404);

        return require database_path('data/site/'.$locale.'.php');
    }
}
