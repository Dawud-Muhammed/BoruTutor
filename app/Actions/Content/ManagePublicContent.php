<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Models\PublicContentRevision;
use App\Models\User;
use App\Queries\PublishedContent;
use App\Queries\ReferenceData;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use App\Support\Content\FieldReviews;
use App\Support\Content\SiteFields;
use App\Support\Localization\FieldMessages;
use App\Support\Localization\Languages;

final readonly class ManagePublicContent
{
    public function __construct(private Authority $authority, private AccessAudit $audit, private ReferenceData $references) {}

    /**
     * @param  array<array-key,mixed>  $fields
     * @param  array<array-key,mixed>  $popular
     */
    public function draft(User $actor, string $locale, int $version, array $fields, array $popular, ?int $englishVersion = null): PublicContentRevision
    {
        return $this->authority->admin($actor, function (User $owner) use ($locale, $version, $fields, $popular, $englishVersion): PublicContentRevision {
            if ($locale !== 'en' && $englishVersion !== null) {
                $this->latest('en', $englishVersion);
            }
            $current = $this->latest($locale, $version);

            return $this->saveDraft($owner, $locale, $current, $fields, $popular);
        });
    }

    /**
     * @param  array<array-key,mixed>  $fields
     * @param  array<array-key,mixed>  $popular
     * @param  array<string,array{hash:string,mode:string,version:int,actor:?int}>  $stamps
     */
    public function saveDraft(User $owner, string $locale, ?PublicContentRevision $current, array $fields, array $popular, array $stamps = []): PublicContentRevision
    {
        $values = SiteFields::validate($fields, complete: false);
        $reviews = $locale === 'en' ? null : $stamps + FieldReviews::edited($current, $values, FieldReviews::english(), $owner->id);
        $new = ! $current || $current->published_at !== null;
        $draft = $new ? new PublicContentRevision : $current;
        $draft->forceFill([
            'locale' => $locale,
            'version' => ($current->version ?? 0) + 1,
            'fields' => $values,
            'reviews' => $reviews,
            'popular' => $this->subjects($popular),
            'creator_id' => $draft->creator_id ?? $owner->id,
            'editor_id' => $owner->id,
        ])->saveOrFail();
        $this->record($owner, $draft, $new ? 'content.drafted' : 'content.edited');

        return $draft;
    }

    public function publish(User $actor, string $locale, int $version, string $reason, bool $retain = false, ?int $englishVersion = null): PublicContentRevision
    {
        return $this->authority->admin($actor, function (User $owner) use ($locale, $version, $reason, $retain, $englishVersion): PublicContentRevision {
            $draft = $this->latest($locale, $version);
            if (! $draft || $draft->published_at !== null) {
                throw FieldMessages::failure('version', 'publishing.contentStale');
            }

            if ($locale !== 'en') {
                if ($englishVersion !== null) {
                    $this->latest('en', $englishVersion);
                }
                FieldReviews::ensureReady($draft, FieldReviews::english(true)->fields ?? PublishedContent::initial('en'), $retain);
            }

            return $this->release($owner, $draft, $version, $reason);
        });
    }

    public function restore(User $actor, string $locale, int $version, int $source, string $reason, bool $replaceDraft = false, ?int $englishVersion = null, bool $retain = false): PublicContentRevision
    {
        return $this->authority->admin($actor, function (User $owner) use ($locale, $version, $source, $reason, $replaceDraft, $englishVersion, $retain): PublicContentRevision {
            $current = $this->latest($locale, $version);
            if (! $current || (! $current->published_at && ! $replaceDraft)) {
                throw FieldMessages::failure('version', 'publishing.contentStale');
            }
            $previous = PublicContentRevision::where('locale', $locale)
                ->whereNotNull('published_at')->where('version', '<', $version)->find($source);
            if (! $previous) {
                throw FieldMessages::failure('version', 'publishing.contentStale');
            }
            if ($locale !== 'en') {
                if ($englishVersion !== null) {
                    $this->latest('en', $englishVersion);
                }
                if (! $retain) {
                    FieldReviews::ensureReady($previous, FieldReviews::english(true)->fields ?? PublishedContent::initial('en'), false);
                }
            }
            if (! $current->published_at) {
                // Coordinated rollback explicitly replaces the matching draft. Keep every published row immutable.
                $current->forceFill(['fields' => $previous->fields, 'popular' => $previous->popular, 'reviews' => $previous->reviews, 'version' => ++$version, 'editor_id' => $owner->id])->saveOrFail();
                $current->restored_from = $previous->id;

                return $this->release($owner, $current, $version, $reason);
            }
            $copy = (new PublicContentRevision)->forceFill([
                'locale' => $locale,
                'reviews' => $previous->reviews, 'fields' => $previous->fields, 'popular' => $previous->popular,
                'creator_id' => $owner->id, 'editor_id' => $owner->id,
                'restored_from' => $previous->id,
            ]);

            return $this->release($owner, $copy, $version, $reason);
        });
    }

    private function release(User $owner, PublicContentRevision $release, int $version, string $reason): PublicContentRevision
    {
        if (! in_array($reason, AccessAudit::REASONS, true)) {
            throw FieldMessages::failure('reason', 'governance.invalidField');
        }
        SiteFields::validate($release->fields, complete: true);
        $this->subjects($release->popular);
        $release->forceFill([
            'publisher_id' => $owner->id, 'published_at' => now(), 'version' => $version + 1,
        ])->saveOrFail();
        $this->record($owner, $release, $release->restored_from ? 'content.restored' : 'content.published', $reason);

        return $release;
    }

    public function latest(string $locale, int $version): ?PublicContentRevision
    {
        abort_unless(Languages::valid($locale) !== null, 404);
        $latest = PublicContentRevision::where('locale', $locale)->orderByDesc('version')->lockForUpdate()->first();
        if (($latest->version ?? 0) !== $version) {
            throw FieldMessages::failure('version', 'publishing.contentStale');
        }

        return $latest;
    }

    /**
     * @param  array<array-key,mixed>  $codes
     * @return list<string>
     */
    private function subjects(array $codes): array
    {
        $active = array_column($this->references->search('subject', lock: true), 'code');
        $checked = [];
        foreach ($codes as $code) {
            if (! is_string($code) || ! in_array($code, $active, true) || in_array($code, $checked, true)) {
                throw FieldMessages::failure('popular', 'publishing.contentSubjects');
            }
            $checked[] = $code;
        }
        if (! array_is_list($codes) || count($checked) > 3) {
            throw FieldMessages::failure('popular', 'publishing.contentSubjects');
        }

        return $checked;
    }

    private function record(User $owner, PublicContentRevision $revision, string $action, ?string $reason = null): void
    {
        $this->audit->record($owner, $action, 'content', $revision->id,
            ['version' => $revision->version - 1], ['version' => $revision->version], $reason);
    }
}
