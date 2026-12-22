<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Media;
use App\Services\Media\PhotoStorage;
use App\Support\SecurityLog;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use League\Flysystem\UnableToDeleteFile;

final class PrunePhoto implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(private readonly string $uuid)
    {
        $this->onConnection('database')->beforeCommit();
    }

    public function handle(PhotoStorage $storage): bool
    {
        return DB::transaction(function () use ($storage): bool {
            $media = Media::eligibleForRemoval()->where('public_id', $this->uuid)
                ->lock('FOR UPDATE SKIP LOCKED')->first();
            if (! $media) {
                return false;
            }
            if (! $storage->delete($media)) {
                throw UnableToDeleteFile::atLocation('private media');
            }
            SecurityLog::record(match ($media->purpose) {
                'message_attachment' => 'attachment.pruned', 'branding' => 'branding.pruned', 'tutor_evidence' => 'evidence.pruned', default => 'photo.pruned'
            }, $media->owner_id);
            $media->delete();

            return true;
        });
    }
}
