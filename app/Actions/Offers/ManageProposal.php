<?php

declare(strict_types=1);

namespace App\Actions\Offers;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Services\Offers\OfferBook;
use App\Services\Offers\TutorMatch;
use App\Services\Requests\RequestEvents;
use Illuminate\Support\Facades\DB;

final readonly class ManageProposal
{
    public function __construct(private OfferBook $book, private TutorMatch $match, private RequestEvents $events) {}

    public function execute(User $actor, TutoringRequest $request, int $revision, int $proposalId, int $version, string $operation): void
    {
        DB::transaction(function () use ($actor, $request, $revision, $proposalId, $version, $operation) {
            $withdraw = $operation === 'withdraw';
            $r = $this->book->lock($actor, $request, $revision, ! $withdraw);
            $row = $this->book->current($r, $proposalId, $version, $withdraw ? $actor->id : null);

            $changes = ['shortlisted' => false];
            $recipients = [];
            if ($withdraw || $operation === 'decline') {
                $changes['updated_at'] = now();
                $changes['status'] = $withdraw ? 'withdrawn' : 'declined';
                $event = $withdraw ? 'retracted' : 'declined';
                $recipients[] = $withdraw ? $r->customer_id : $row->tutor_id;
                DB::table('tutor_invitations')->where('proposal_id', $proposalId)->whereIn('status', ['pending', 'accepted'])
                    ->update(['status' => 'closed', 'updated_at' => now()]);
            } else {
                abort_unless(in_array($operation, ['shortlist', 'unlist'], true), 422);
                $changes['shortlisted'] = $operation === 'shortlist';
                if ($changes['shortlisted'] === $row->shortlisted) {
                    return;
                }
                if ($changes['shortlisted']) {
                    $this->match->assertEligible($r, $row->tutor_id);
                    abort_if($row->request_version !== $revision, 409);
                }
                $event = $changes['shortlisted'] ? 'shortlisted' : 'unlisted';
            }
            DB::table('tutor_proposals')->where('id', $proposalId)->update($changes);
            $this->events->record($r, $actor, $event, $recipients, $proposalId, $version);
        }, 3);
    }
}
