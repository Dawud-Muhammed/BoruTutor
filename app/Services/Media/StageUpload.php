<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Media;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final readonly class StageUpload
{
    public function __construct(private PhotoStorage $storage) {}

    /**
     * Reserve a cleanup record before any filesystem write can outlive rollback.
     * Lock the parent and verify ownership and revision in both transactions.
     *
     * @template T
     *
     * @param  'profile_photo'|'tutor_evidence'|'message_attachment'  $purpose
     * @param  Closure():T  $lock
     * @param  Closure(T, Media):void  $activate
     */
    public function store(User $owner, string $purpose, string $jpeg, Closure $lock, Closure $activate): void
    {
        $evidence = $purpose !== 'profile_photo';
        $bytes = $evidence ? Crypt::encryptString($jpeg) : $jpeg;
        $size = getimagesizefromstring($jpeg);
        abort_unless($size && $size[2] === IMAGETYPE_JPEG, 503);
        $media = DB::transaction(function () use ($lock, $owner, $purpose, $bytes, $size, $evidence): Media {
            $lock();
            if ($purpose === 'message_attachment') {
                // Two conversations may share the same uploader and pending allowance.
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['upload.'.$owner->id]);
            }
            // Permanent review history never enters the cleanup queue.
            $pending = Media::where('owner_id', $owner->id)->where('purpose', $purpose)
                ->whereNotNull('delete_after')
                ->when($evidence, fn ($rows) => $rows->whereRaw("retain_until IS DISTINCT FROM 'infinity'"))
                ->count();
            abort_if($pending >= config('media.pending_limit'), 429);

            $key = bin2hex(random_bytes(24));

            return Media::forceCreate([
                'public_id' => (string) Str::uuid(), 'owner_id' => $owner->id,
                'purpose' => $purpose, 'visibility' => 'private', 'status' => 'staged',
                'disk' => 'private-media', 'storage_key' => match ($purpose) {
                    'message_attachment' => "messages/{$key}.enc",
                    'tutor_evidence' => "evidence/{$key}.enc",
                    default => "photos/{$key}.jpg",
                },
                'mime_type' => 'image/jpeg', 'byte_size' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
                'width' => $size[0], 'height' => $size[1], 'delete_after' => now()->addHour(),
            ]);
        });
        if (DB::transactionLevel() > 0) {
            DB::afterRollBack(fn () => $this->storage->delete($media));
        }

        try {
            DB::transaction(function () use ($lock, $media, $bytes, $activate): void {
                $parent = $lock();
                $staged = Media::whereKey($media->id)->where('owner_id', $media->owner_id)
                    ->where('purpose', $media->purpose)->where('status', 'staged')
                    ->where('delete_after', '>', now())->lockForUpdate()->firstOrFail();
                $this->storage->write($staged, $bytes);
                $activate($parent, $staged);
            });
        } catch (Throwable $e) {
            Media::whereKey($media->id)->where('status', 'staged')->update(['status' => 'failed', 'delete_after' => now()]);
            throw $e;
        }
    }
}
