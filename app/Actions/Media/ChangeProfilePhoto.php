<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Actions\Notifications\NotifyPhotoChange;
use App\Jobs\PrunePhoto;
use App\Models\Media;
use App\Models\User;
use App\Services\Media\ProfileImage;
use App\Services\Media\StageUpload;
use App\Support\SecurityLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class ChangeProfilePhoto
{
    public function __construct(private ProfileImage $image, private StageUpload $storage) {}

    /** Call at the transaction root so the staged row survives a process crash. */
    public function replace(User $actor, int $revision, UploadedFile $file, int $zoom = 100, int $x = 0, int $y = 0, int $rotation = 0): void
    {
        Gate::forUser($actor)->authorize('create', Media::class);
        $jpeg = $this->image->render($file, $zoom, $x, $y, $rotation);

        $this->storage->store($actor, 'profile_photo', $jpeg,
            fn (): User => $this->lock($actor, $revision),
            $this->activate(...),
        );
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
