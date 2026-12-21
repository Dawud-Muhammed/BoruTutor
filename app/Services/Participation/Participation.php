<?php

declare(strict_types=1);

namespace App\Services\Participation;

use App\Enums\AccountCategory;
use App\Jobs\DeliverNotification;
use App\Models\User;
use App\Notifications\ParticipationChanged;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;

final class Participation
{
    public static function member(User $actor): bool
    {
        return $actor->category === AccountCategory::Member && $actor->isEligible();
    }

    /**
     * Serialize short relationship changes, including writes spanning several rosters.
     * Lock in the same order as access changes, before any domain row.
     *
     * @template T
     *
     * @param  Closure(User):T  $operation
     * @return T
     */
    public static function write(User $actor, Closure $operation): mixed
    {
        return app(Authority::class)->reviewTransaction(static function () use ($actor, $operation) {
            self::lockRelationships(write: true);
            $current = User::lockForUpdate()->findOrFail($actor->id);
            abort_unless(self::member($current) && $current->session_version === $actor->session_version, 403);

            return $operation($current);
        });
    }

    /** Check a roster under a shared lock before locking any of its accounts. */
    public static function lockRelationships(bool $write = false): void
    {
        DB::select($write
            ? "SELECT pg_advisory_xact_lock(hashtext('borututor.participation'))"
            : "SELECT pg_advisory_xact_lock_shared(hashtext('borututor.participation'))");
    }

    /** @param array<int,int> $notify */
    public static function record(User $actor, string $action, int $id, int $version = 1, array $notify = [], ?int $host = null): void
    {
        if (! DB::transactionLevel() || config('queue.connections.database.driver') !== 'database'
            || (config('queue.connections.database.connection') ?? config('database.default')) !== config('database.default')) {
            throw new LogicException('Changes, audit and inbox must share a transaction.');
        }
        app(AccessAudit::class)->record($actor, $action, 'participation', $id, after: ['version' => $version]);
        foreach (array_unique($notify) as $recipient) {
            $type = $recipient === $host && $action === 'observation.withdrawn' ? 'observation.host' : $action;
            self::notify($recipient, $type, $id, $version);
        }
    }

    public static function notify(int $recipient, string $type, int $id, int $version): void
    {
        if (! DB::transactionLevel()) {
            throw new LogicException('Queue participation notices inside the change transaction.');
        }
        DeliverNotification::dispatch($recipient, new ParticipationChanged($recipient, $type, $id, $version))
            ->onConnection('database')->beforeCommit();
    }
}
