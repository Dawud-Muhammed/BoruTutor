<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Models\BrandingRevision;
use App\Models\Media;
use App\Models\User;
use App\Queries\Branding;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use App\Services\Media\BrandImage;
use App\Services\Media\BrandStorage;
use App\Support\Content\BrandAssets;
use App\Support\Localization\FieldMessages;
use Illuminate\Http\UploadedFile;
use Throwable;

final readonly class ManageBranding
{
    public function __construct(
        private Authority $authority,
        private AccessAudit $audit,
        private Branding $branding,
        private BrandImage $image,
        private BrandStorage $storage,
    ) {}

    public function draft(User $actor, int $version, string $slot, UploadedFile $file, int $zoom = 100, int $x = 0, int $y = 0): BrandingRevision
    {
        $this->authority->owner($actor);
        $images = $this->image->render($file, $slot, $zoom, $x, $y);
        $ids = $this->authority->admin($actor, function (User $owner) use ($version, $images): array {
            $this->lock($version);

            return $this->storage->reserve($owner, $images);
        });
        try {
            return $this->authority->admin($actor, function (User $owner) use ($version, $images, $ids): BrandingRevision {
                $current = $this->lock($version);
                $this->storage->activate($owner, $ids, $images);
                $draft = $current?->draft() ? $current : new BrandingRevision;
                $old = $draft->assets();
                $assets = $current?->discarded_at ? $this->branding->published()?->assets() : $current?->assets();
                $draft->forceFill(['version' => $version + 1, 'creator_id' => $owner->id] + $ids + ($assets ?? []))->saveOrFail();
                $this->storage->retireUnused(array_intersect_key($old, $ids));
                $this->record($owner, $draft, 'branding.drafted');

                return $draft;
            });
        } catch (Throwable $exception) {
            Media::whereIn('public_id', $ids)->where('status', 'staged')->update(['status' => 'failed', 'delete_after' => now()]);
            throw $exception;
        }
    }

    public function discard(User $actor, int $version, string $reason): void
    {
        $this->authority->admin($actor, function (User $owner) use ($version, $reason): void {
            $draft = $this->requireDraft($owner, $version);
            $assets = $draft->assets();
            $draft->forceFill(['version' => $version + 1, 'discarded_at' => now()] +
                array_fill_keys(array_keys(BrandAssets::OUTPUTS), null))->saveOrFail();
            $this->storage->retireUnused($assets);
            $this->record($owner, $draft, 'branding.discarded', $reason);
        });
    }

    public function publish(User $actor, int $version, string $reason): BrandingRevision
    {
        return $this->authority->admin($actor, function (User $owner) use ($version, $reason): BrandingRevision {
            return $this->release($owner, $this->requireDraft($owner, $version), $version, $reason);
        });
    }

    public function restore(User $actor, int $version, int $source, string $reason): BrandingRevision
    {
        return $this->authority->admin($actor, function (User $owner) use ($version, $source, $reason): BrandingRevision {
            if ($this->lock($version)?->draft()) {
                throw FieldMessages::failure('version', 'publishing.contentStale');
            }
            $previous = $source ? BrandingRevision::whereNotNull('published_at')->where('creator_id', $owner->id)->find($source) : null;
            if ($source && ! $previous) {
                throw FieldMessages::failure('version', 'publishing.contentStale');
            }
            $copy = (new BrandingRevision)->forceFill(['creator_id' => $owner->id, 'restored_from' => $previous?->id] + ($previous?->assets() ?? []));

            return $this->release($owner, $copy, $version, $reason);
        });
    }

    private function release(User $owner, BrandingRevision $revision, int $version, string $reason): BrandingRevision
    {
        $this->storage->verify($revision);
        $event = $revision->exists ? 'branding.published' : 'branding.restored';
        $revision->forceFill(['version' => $version + 1, 'published_at' => now(), 'publisher_id' => $owner->id])->saveOrFail();
        $this->record($owner, $revision, $event, $reason);

        return $revision;
    }

    private function lock(int $version): ?BrandingRevision
    {
        $current = BrandingRevision::orderByDesc('version')->lockForUpdate()->first();
        if (($current->version ?? 0) !== $version) {
            throw FieldMessages::failure('version', 'publishing.contentStale');
        }

        return $current;
    }

    private function requireDraft(User $owner, int $version): BrandingRevision
    {
        $draft = $this->lock($version);
        if (! $draft?->draft() || $draft->creator_id !== $owner->id) {
            throw FieldMessages::failure('version', 'publishing.contentStale');
        }

        return $draft;
    }

    private function record(User $owner, BrandingRevision $revision, string $event, ?string $reason = null): void
    {
        if ($reason !== null && ! in_array($reason, AccessAudit::REASONS, true)) {
            throw FieldMessages::failure('reason', 'governance.invalidField');
        }
        $this->audit->record($owner, $event, 'branding', $revision->id,
            ['version' => $revision->version - 1], ['version' => $revision->version], $reason);
    }
}
