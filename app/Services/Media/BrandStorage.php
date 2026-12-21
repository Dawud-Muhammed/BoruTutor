<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\BrandingRevision;
use App\Models\Media;
use App\Models\User;
use App\Support\Content\BrandAssets;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class BrandStorage
{
    public function __construct(private PhotoStorage $storage) {}

    /**
     * Reserve rows before writing to private storage. A crashed write is then
     * always covered by the same expiry sweep as other staged media.
     *
     * @param  array<string,string>  $images
     * @return array<string,string>
     */
    public function reserve(User $owner, array $images): array
    {
        $pending = Media::where('owner_id', $owner->id)->where('purpose', 'branding')
            ->where('status', 'staged')->count();
        abort_if($pending + count($images) > config('media.pending_limit'), 429);
        $ids = [];
        foreach ($images as $key => $bytes) {
            [$width, $height, $format] = BrandAssets::OUTPUTS[$key];
            $media = Media::forceCreate([
                'public_id' => (string) Str::uuid(), 'owner_id' => $owner->id,
                'purpose' => 'branding', 'visibility' => 'private', 'status' => 'staged',
                'disk' => 'private-media', 'storage_key' => 'branding/'.bin2hex(random_bytes(24)).'.'.$format,
                'mime_type' => 'image/'.$format, 'byte_size' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
                'width' => $width, 'height' => $height, 'delete_after' => now()->addHour(),
            ]);
            if (DB::transactionLevel() > 1) {
                DB::afterRollBack(fn () => $this->storage->delete($media));
            }
            $ids[$key] = $media->public_id;
        }

        return $ids;
    }

    /**
     * @param  array<string,string>  $ids
     * @param  array<string,string>  $images
     */
    public function activate(User $owner, array $ids, array $images): void
    {
        $staged = Media::where('owner_id', $owner->id)->where('purpose', 'branding')
            ->where('status', 'staged')->where('delete_after', '>', now())
            ->whereIn('public_id', $ids)->lockForUpdate()->get()->keyBy('public_id');
        foreach ($ids as $key => $uuid) {
            $media = $staged->get($uuid);
            abort_if($media === null, 409);
            $this->storage->write($media, $images[$key]);
            $media->forceFill(['status' => 'active', 'delete_after' => null])->saveOrFail();
        }
    }

    /** @param array<string,string> $old */
    public function retireUnused(array $old): void
    {
        if ($old !== []) {
            Media::unreferencedBranding()->whereIn('public_id', $old)
                ->update(['status' => 'retired', 'delete_after' => now()]);
        }
    }

    public function verify(BrandingRevision $revision): void
    {
        $assets = $revision->assets();
        $rows = Media::where('owner_id', $revision->creator_id)->where('purpose', 'branding')
            ->where('status', 'active')->whereIn('public_id', $assets)->sharedLock()->get()->keyBy('public_id');
        foreach ($assets as $key => $id) {
            $media = $rows->get($id);
            if (! $media || ! $this->validFormat($media, $key)) {
                throw FieldMessages::failure('brand', 'branding.brandUnavailable');
            }
            try {
                $this->storage->read($media);
            } catch (HttpException) {
                throw FieldMessages::failure('brand', 'branding.brandUnavailable');
            }
        }
    }

    private function validFormat(Media $media, string $key): bool
    {
        [$width, $height, $format] = BrandAssets::OUTPUTS[$key];

        return $media->width === $width && $media->height === $height && $media->mime_type === 'image/'.$format;
    }

    /** @return array{string,string} */
    public function read(int $version, string $key, ?User $owner): array
    {
        abort_unless($version >= 1 && $version <= 2147483647 && isset(BrandAssets::OUTPUTS[$key]), 404);
        $media = Media::query()->select('media.*')
            ->join('branding_revisions as release', 'media.public_id', '=', 'release.'.$key)
            ->whereColumn('media.owner_id', 'release.creator_id')
            ->where('release.version', $version)->whereNull('release.discarded_at')
            ->when($owner, fn ($rows) => $rows->where('release.creator_id', $owner->id),
                fn ($rows) => $rows->whereNotNull('release.published_at'))
            ->where('media.purpose', 'branding')->where('media.status', 'active')
            ->where('media.visibility', 'private')->firstOrFail();
        abort_unless($this->validFormat($media, $key), 404);

        return [$this->storage->read($media), $media->mime_type];
    }
}
