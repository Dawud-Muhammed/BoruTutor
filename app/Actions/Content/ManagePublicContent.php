<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Models\PublicContentRevision;
use App\Models\User;
use App\Queries\ReferenceData;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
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
    public function draft(User $actor, string $locale, int $version, array $fields, array $popular): PublicContentRevision
    {
        return $this->authority->admin($actor, function (User $owner) use ($locale, $version, $fields, $popular): PublicContentRevision {
            $current = $this->latest($locale, $version);
            $new = ! $current || $current->published_at !== null;
            $draft = $new ? new PublicContentRevision : $current;
            $draft->forceFill([
                'locale' => $locale,
                'version' => $version + 1,
                'fields' => SiteFields::validate($fields, complete: false),
                'popular' => $this->subjects($popular),
                'creator_id' => $draft->creator_id ?? $owner->id,
                'editor_id' => $owner->id,
            ])->saveOrFail();
            $this->record($owner, $draft, $new ? 'content.drafted' : 'content.edited');

            return $draft;
        });
    }

    public function publish(User $actor, string $locale, int $version, string $reason): PublicContentRevision
    {
        return $this->authority->admin($actor, function (User $owner) use ($locale, $version, $reason): PublicContentRevision {
            $draft = $this->latest($locale, $version);
            if (! $draft || $draft->published_at !== null) {
                throw FieldMessages::failure('version', 'publishing.contentStale');
            }

            return $this->release($owner, $draft, $version, $reason);
        });
    }

    public function restore(User $actor, string $locale, int $version, int $source, string $reason): PublicContentRevision
    {
        return $this->authority->admin($actor, function (User $owner) use ($locale, $version, $source, $reason): PublicContentRevision {
            $current = $this->latest($locale, $version);
            if (! $current?->published_at) {
                throw FieldMessages::failure('version', 'publishing.contentStale');
            }
            $previous = PublicContentRevision::where('locale', $locale)
                ->whereNotNull('published_at')->where('version', '<', $version)->find($source);
            if (! $previous) {
                throw FieldMessages::failure('version', 'publishing.contentStale');
            }
            $copy = (new PublicContentRevision)->forceFill([
                'locale' => $locale,
                'fields' => $previous->fields, 'popular' => $previous->popular,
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

    private function latest(string $locale, int $version): ?PublicContentRevision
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
