<?php

declare(strict_types=1);

namespace App\Services\Requests;

use App\Jobs\DeliverNotification;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Notifications\RequestChanged;
use App\Services\Access\AccessAudit;
use Illuminate\Support\Facades\DB;
use LogicException;

final readonly class RequestEvents
{
    public function __construct(private AccessAudit $audit) {}

    /** @param array<int,int> $recipients */
    public function record(TutoringRequest $request, User $actor, string $operation, array $recipients = [], ?int $target = null, ?int $version = null): void
    {
        if (! DB::transactionLevel() || config('queue.connections.database.driver') !== 'database'
            || (config('queue.connections.database.connection') ?? config('database.default')) !== config('database.default')) {
            throw new LogicException('Request audit and delivery must share the transaction.');
        }
        $this->audit->record($actor, 'request.'.$operation, 'marketplace', $request->id,
            after: ['record_id' => $target, 'version' => $version ?? $request->version, 'request_revision' => $request->revision]);
        $winner = $operation === 'hired'
            ? DB::table('tutor_hires')->where('request_id', $request->id)->value('tutor_id') : null;
        $change = implode('.', [$request->id, $request->version, $request->revision, $operation, $target, $version]);
        foreach (array_unique($recipients) as $recipient) {
            $event = $winner && ! in_array($recipient, [$request->customer_id, $winner], true) ? 'closed' : $operation;
            // Queue rows are committed with the domain changes. A worker can
            // only see them after commit, including on a failed HTTP response.
            DeliverNotification::dispatch($recipient, new RequestChanged($recipient, $request->id, $event, $change, $event === 'invited' ? $target : null))
                ->onConnection('database')->beforeCommit();
        }
    }
}
