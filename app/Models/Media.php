<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Content\BrandAssets;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $owner_id
 * @property string $public_id
 * @property string $status
 * @property string $purpose
 * @property string $visibility
 * @property string $disk
 * @property string $storage_key
 * @property string $sha256
 * @property int $width
 * @property int $height
 * @property string $mime_type
 * @property int $byte_size
 */
#[Hidden(['disk', 'storage_key', 'owner_id', 'sha256'])]
final class Media extends Model
{
    protected $table = 'media';

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Builder<self> */
    public static function unreferencedBranding(): Builder
    {
        return self::where('purpose', 'branding')->whereNotExists(function ($query): void {
            $query->selectRaw('1')->from('branding_revisions');
            foreach (array_keys(BrandAssets::OUTPUTS) as $key) {
                $query->orWhereColumn('branding_revisions.'.$key, 'media.public_id');
            }
        });
    }

    /** @return Builder<self> */
    public static function eligibleForRemoval(): Builder
    {
        return self::query()->where('visibility', 'private')
            ->where(fn ($rows) => $rows->whereIn('purpose', ['profile_photo', 'tutor_evidence', 'message_attachment'])
                ->orWhereIn('id', self::unreferencedBranding()->select('id')))
            ->where(fn ($rows) => $rows->whereNull('owner_id')->orWhere('delete_after', '<=', now()))
            ->where(fn ($rows) => $rows->whereNull('retain_until')->orWhere('retain_until', '<=', now()))
            // File deletion happens before the database row is removed. Check the binding here
            // even if an active file ever receives a cleanup deadline by mistake.
            ->whereNotExists(fn ($files) => $files->selectRaw('1')->from('message_attachments')
                ->whereColumn('media_id', 'media.id')->whereNotNull('message_id'))
            ->whereNotExists(fn ($users) => $users->selectRaw('1')->from('users')->whereColumn('photo_uuid', 'media.public_id'))
            ->whereNotExists(fn ($qualifications) => $qualifications->selectRaw('1')->from('tutor_qualifications')->whereColumn('evidence_uuid', 'media.public_id'));
    }
}
