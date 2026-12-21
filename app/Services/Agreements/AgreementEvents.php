<?php

declare(strict_types=1);

namespace App\Services\Agreements;

use App\Jobs\DeliverNotification;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Notifications\AgreementChanged;
use App\Services\Access\AccessAudit;
use Illuminate\Support\Facades\DB;
use LogicException;

final readonly class AgreementEvents
{
    public function __construct(private AccessAudit $audit) {}

    /** @param array<int,int> $recipients */
    public function record(TutoringRequest $request, User $actor, string $operation, array $recipients, int $revision): void
    {
        if (! DB::transactionLevel() || config('queue.connections.database.driver') !== 'database'
            || (config('queue.connections.database.connection') ?? config('database.default')) !== config('database.default')) {
            throw new LogicException('Agreement history and inbox must share a transaction.');
        }
        $event = $this->audit->record($actor, 'agreement.'.$operation, 'marketplace', $request->id,
            after: ['version' => $revision, 'request_revision' => $request->revision]);

        // The immutable audit event distinguishes two separate consent changes on one revision.
        if ($recipients) {
            foreach (array_unique($recipients) as $recipient) {
                DeliverNotification::dispatch($recipient, new AgreementChanged($recipient, $request->id, $operation, $event))
                    ->onConnection('database')->beforeCommit();
            }
        }
    }
}
