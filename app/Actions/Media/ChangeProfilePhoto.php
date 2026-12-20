<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Actions\Notifications\NotifyPhotoChange;
use App\Jobs\PrunePhoto;
use App\Models\Media;
use App\Models\User;
use App\Services\Media\PhotoStorage;
use App\Services\Media\ProfileImage;
use App\Support\SecurityLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

final readonly class ChangeProfilePhoto
{
    public function __construct(private ProfileImage $image, private PhotoStorage $storage) {}

    /** Call at the transaction root so the staged row survives a process crash. */
    public function replace(User $actor, int $revision, UploadedFile $file, int $zoom = 100, int $x = 0, int $y = 0, int $rotation = 0): void
    {
        Gate::forUser($actor)->authorize('create', Media::class);
        $jpeg = $this->image->render($file, $zoom, $x, $y, $rotation);

        // Reserve a cleanup record before any filesystem write can outlive rollback.
        $media = DB::transaction(function () use ($actor, $revision, $jpeg): Media {
            $current = $this->lock($actor, $revision);
            abort_if(Media::where('owner_id', $current->id)->whereNotNull('delete_after')->count() >= config('media.pending_limit'), 429);

            return Media::forceCreate([
                'public_id' => (string) Str::uuid(), 'owner_id' => $current->id,
                'purpose' => 'profile_photo', 'visibility' => 'private', 'status' => 'staged',
                'disk' => 'private-media', 'storage_key' => 'photos/'.bin2hex(random_bytes(24)).'.jpg',
                'mime_type' => 'image/jpeg', 'byte_size' => strlen($jpeg), 'sha256' => hash('sha256', $jpeg),
                'width' => ProfileImage::SIZE, 'height' => ProfileImage::SIZE, 'delete_after' => now()->addHour(),
            ]);
        });

        if (DB::transactionLevel() > 0) {
            // An enclosing rollback would remove the reservation as well.
            DB::afterRollBack(fn () => $this->storage->delete($media));
        }

        try {
            DB::transaction(function () use ($actor, $revision, $media, $jpeg): void {
                $current = $this->lock($actor, $revision);
                $staged = Media::whereKey($media->id)->where('owner_id', $current->id)->where('status', 'staged')->where('delete_after', '>', now())->lockForUpdate()->firstOrFail();
                $this->storage->write($staged, $jpeg);
                $this->activate($current, $staged);
            });
        } catch (Throwable $e) {
            Media::whereKey($media->id)->where('status', 'staged')->update(['status' => 'failed', 'delete_after' => now()]);
            throw $e;
        }
    }

    public function remove(User $actor, int $revision): void
    {
        DB::transaction(function () use ($actor, $revision): void {
            $current = $this->lock($actor, $revision);
            abort_if($current->photo_uuid === null, 409);
            $this->activate($current, null);
        });
    }

    private function lock(User $actor, int $revision): User
    {
        $current = $actor->lockForAccountChange();
        Gate::forUser($current)->authorize('create', Media::class);
        abort_if($current->photo_revision !== $revision, 409);

        return $current;
    }

    private function activate(User $current, ?Media $replacement): void
    {
        if ($current->photo_uuid) {
            $old = Media::where('public_id', $current->photo_uuid)->lockForUpdate()->firstOrFail();
            Gate::forUser($current)->authorize('view', $old);
            $old->forceFill(['status' => 'retired', 'delete_after' => now()])->saveOrFail();
            PrunePhoto::dispatch($old->public_id);
        }
        $replacement?->forceFill(['status' => 'active', 'delete_after' => null])->saveOrFail();
        $current->photo_uuid = $replacement?->public_id;
        $current->photo_revision++;
        $current->saveOrFail();
        SecurityLog::record($replacement ? 'photo.changed' : 'photo.removed', $current->id);
        app(NotifyPhotoChange::class)->handle($current, $current->photo_revision, $replacement === null);
    }
}
