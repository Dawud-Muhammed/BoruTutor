<?php

declare(strict_types=1);

namespace App\Support\Content;

use App\Models\PublicContentRevision;
use App\Queries\PublishedContent;
use App\Support\Localization\FieldMessages;

/** @phpstan-type Review array{hash:string,mode:string,version:int,actor:?int} */
final class FieldReviews
{
    public static function english(bool $published = false): ?PublicContentRevision
    {
        return PublicContentRevision::where('locale', 'en')->when($published, fn ($query) => $query->whereNotNull('published_at'))->orderByDesc('version')->first();
    }

    /** @return Review */
    public static function stamp(string $value, int $version, string $mode, ?int $actor): array
    {
        return ['hash' => hash('sha256', $value), 'version' => $version, 'mode' => $mode, 'actor' => $actor];
    }

    /** Legacy localizations have no evidence of a human review against a later English edit.
     * @return array<string,Review>
     */
    public static function baseline(PublicContentRevision $row): array
    {
        if ($row->reviews !== null) {
            return $row->reviews;
        }
        $history = [];
        // An installed site's first English release may predate the packaged starter.
        $initial = PublicContentRevision::where('locale', 'en')->where('version', 1)->whereNotNull('published_at')->first()->fields ?? PublishedContent::initial('en');
        foreach (array_intersect_key($initial, SiteFields::translatable()) as $key => $english) {
            $history[$key] = self::stamp($english, 1, 'initial', null);
        }

        return $history;
    }

    /** @param array<string,string> $values
     * @return array<string,Review>
     */
    public static function edited(?PublicContentRevision $old, array $values, ?PublicContentRevision $english, int $actor): array
    {
        $reviews = $old ? self::baseline($old) : [];
        $previous = $old->fields ?? [];
        $source = $english->fields ?? PublishedContent::initial('en');
        foreach (SiteFields::translatable() as $key => $_) {
            if (($previous[$key] ?? null) !== $values[$key]) {
                $reviews[$key] = self::stamp($source[$key], $english->version ?? 0, 'manual', $actor);
            }
        }

        return $reviews;
    }

    /** @param array<string,string> $source
     * @return array<string,string>
     */
    public static function states(PublicContentRevision $target, array $source): array
    {
        $reviews = self::baseline($target);
        $values = $target->fields;
        $states = [];
        foreach (SiteFields::translatable() as $field => $_) {
            $review = $reviews[$field] ?? null;
            $states[$field] = match (true) {
                $values[$field] === '' && $source[$field] !== '' => 'missing',
                ! $review || hash('sha256', $source[$field]) !== $review['hash'] => 'outdated',
                $review['mode'] === 'machine' => 'unreviewed',
                $review['mode'] === 'initial' => 'current',
                default => $review['mode'],
            };
        }

        return $states;
    }

    /** @param array<string,string> $source */
    public static function ensureReady(PublicContentRevision $draft, array $source, bool $keepPublished): void
    {
        if ($draft->locale === 'en') {
            return;
        }
        $live = $keepPublished ? PublicContentRevision::where('locale', $draft->locale)->whereNotNull('published_at')->orderByDesc('version')->first()?->fields : null;
        $fields = $draft->fields;
        foreach (self::states($draft, $source) as $key => $status) {
            // An independent release may retain explicitly acknowledged, untouched older public copy.
            if ($status === 'outdated' && $live && $fields[$key] === $live[$key] && (self::baseline($draft)[$key]['mode'] ?? null) !== 'machine') {
                continue;
            }
            if (in_array($status, ['outdated', 'missing', 'unreviewed'], true)) {
                throw FieldMessages::failure('form', 'cms.cmsNotReady');
            }
        }
    }
}
