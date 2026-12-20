<?php

declare(strict_types=1);

namespace App\Actions\Access;

use App\Enums\ReviewPermission;
use App\Jobs\CheckReview;
use App\Models\User;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class QueueReview
{
    public function __construct(private Authority $access, private AccessAudit $audit) {}

    public function execute(User $actor, int $recordId): void
    {
        $allowed = $this->access->reviewTransaction(function () use ($actor, $recordId): bool {
            $current = User::query()->sharedLock()->find($actor->id);
            $record = $this->access->reviews($actor, ReviewPermission::Review->value)->sharedLock()->find($recordId);
            if (! $current || ! $record) {
                $this->audit->record($current, 'review.denied', 'review', $recordId, outcome: 'denied');

                return false;
            }

            // The database queue and event commit together. Only versioned IDs cross the queue.
            $requestId = request()->attributes->get('request_id') ?? Str::uuid()->toString();
            CheckReview::dispatch($current->id, $current->session_version, $current->access_version, $recordId, $record->version, $requestId);
            $this->audit->record($current, 'review.queued', 'review', $recordId, after: [
                'queue_id' => $record->queue_id, 'version' => $record->version,
            ], requestId: $requestId);

            return true;
        });

        if (! $allowed) {
            throw new NotFoundHttpException;
        }
    }
}
