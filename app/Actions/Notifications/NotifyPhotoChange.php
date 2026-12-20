<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Jobs\DeliverNotification;
use App\Models\User;
use App\Notifications\ProfilePhotoChanged;
use Illuminate\Support\Facades\DB;
use LogicException;

final class NotifyPhotoChange
{
    public function handle(User $user, int $revision, bool $removed): void
    {
        if (! DB::transactionLevel() || config('queue.connections.database.driver') !== 'database'
            || (config('queue.connections.database.connection') ?? config('database.default')) !== config('database.default')) {
            throw new LogicException('Photo changes and inbox delivery require one PostgreSQL transaction.');
        }

        // The database queue is the outbox. The worker cannot see this job until commit.
        DeliverNotification::dispatch($user->id, new ProfilePhotoChanged($user->id, $revision, $removed))
            ->onConnection('database')->beforeCommit();
    }
}
