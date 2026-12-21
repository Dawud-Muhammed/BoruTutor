<?php

declare(strict_types=1);

namespace App\Actions\Offers;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Services\Offers\OfferBook;
use App\Services\Offers\TutorMatch;
use App\Services\Requests\RequestEvents;
use Illuminate\Support\Facades\DB;

final readonly class AnswerInvitation
{
    public function __construct(private OfferBook $book, private TutorMatch $match, private RequestEvents $events) {}

    public function execute(User $actor, TutoringRequest $request, int $revision, int $invitationId, string $decision): void
    {
        DB::transaction(function () use ($actor, $request, $revision, $invitationId, $decision) {
            $cancel = $decision === 'cancel';
            $r = $this->book->lock($actor, $request, $revision, $cancel);
            $query = DB::table('tutor_invitations')->where('id', $invitationId)->where('request_id', $r->id);
            if (! $cancel) {
                $query->where('tutor_id', $actor->id);
            }
            $invite = $query->firstOrFail();
            abort_unless($invite->status === 'pending' && $invite->request_version === $revision, 409);
            if ($decision === 'accept') {
                $this->match->assertEligible($r, $actor->id);
            }
            $state = match ($decision) {
                'accept' => 'accepted','decline' => 'declined','cancel' => 'cancelled',default => abort(422),
            };
            $query->update(['status' => $state, 'updated_at' => now()]);
            $this->events->record($r, $actor, $cancel ? 'cancelled' : 'responded',
                [$cancel ? $invite->tutor_id : $r->customer_id], $invite->id, $revision);
        }, 3);
    }
}
