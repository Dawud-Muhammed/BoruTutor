<?php

declare(strict_types=1);

namespace App\Services\Profiles;

use App\Jobs\DeliverNotification;
use App\Models\ProfileSubmission;
use App\Models\User;
use App\Notifications\ProfileReviewed;
use App\Services\Access\AccessAudit;
use App\Services\Agreements\AgreementAccessChanges;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final readonly class VerificationHistory
{
    public function __construct(private AccessAudit $audit) {}

    public function record(User $actor, ProfileSubmission $submission, string $event, ?string $feedback = null, ?string $notes = null): void
    {
        if (! DB::transactionLevel() || config('queue.connections.database.driver') !== 'database'
            || (config('queue.connections.database.connection') ?? config('database.default')) !== config('database.default')) {
            throw new \LogicException('Verification and its inbox job must commit together.');
        }
        $record = $submission->record;
        $recipient = $record->subject_id;
        abort_if($recipient === null, 409);
        if (! in_array($event, ['submitted', 'resubmitted'], true)) {
            // The PostgreSQL transition trigger updates the matching submission atomically.
            DB::table('profile_decisions')->insert([
                'submission_id' => $submission->id, 'actor_id' => $actor->id, 'decision' => $event,
                'feedback' => $feedback !== null ? Crypt::encryptString($feedback) : null,
                'notes' => $notes !== null ? Crypt::encryptString($notes) : null, 'decided_at' => now(),
            ]);
        }
        $this->audit->record($actor, 'verification.'.$event, $submission->kind, $submission->id,
            after: ['record_id' => $record->id, 'queue_id' => $record->queue_id, 'version' => $submission->revision]);
        if (in_array($event, ['invalidated', 'revoked'], true) && $submission->status === 'approved') {
            app(AgreementAccessChanges::class)->notify($actor, $submission->kind, $recipient);
        }
        DeliverNotification::dispatch($recipient, new ProfileReviewed($recipient, $submission->id, $submission->kind, $event))
            ->onConnection('database')->beforeCommit();
    }
}
