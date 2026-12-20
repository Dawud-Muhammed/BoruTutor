<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ReviewPermission;
use App\Models\User;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class CheckReview implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        private readonly int $staffId,
        private readonly int $sessionVersion,
        private readonly int $accessVersion,
        private readonly int $recordId,
        private readonly int $recordVersion,
        private readonly string $requestId,
    ) {
        $this->onConnection('database');
    }

    public function handle(Authority $access, AccessAudit $audit): void
    {
        $access->reviewTransaction(function () use ($access, $audit): void {
            $actor = User::query()->sharedLock()->find($this->staffId);
            $record = $actor && $actor->session_version === $this->sessionVersion && $actor->access_version === $this->accessVersion
                ? $access->reviews($actor, ReviewPermission::Review->value)->where('version', $this->recordVersion)
                    ->lockForUpdate()->find($this->recordId)
                : null;

            if (! $record) {
                $audit->record($actor, 'review.skipped', 'review', $this->recordId, outcome: 'denied', requestId: $this->requestId);

                return;
            }

            // This check confirms access only. It cannot approve a submission or release funds.
            $record->checked_at = now();
            $record->version++;
            $record->save();
            $audit->record($actor, 'review.checked', 'review', $record->id, after: [
                'queue_id' => $record->queue_id, 'version' => $record->version,
            ], requestId: $this->requestId);
        });
    }
}
