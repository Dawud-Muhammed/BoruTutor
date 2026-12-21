<?php

declare(strict_types=1);

namespace App\Actions\Offers;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Services\Offers\OfferBook;
use App\Services\Offers\OfferTerms;
use App\Services\Offers\TutorMatch;
use App\Services\Requests\RequestEvents;
use Illuminate\Support\Facades\DB;

final readonly class AcceptProposal
{
    public function __construct(private OfferBook $book, private TutorMatch $match, private RequestEvents $events) {}

    public function execute(User $customer, TutoringRequest $request, int $revision, int $proposalId, int $version): void
    {
        DB::transaction(function () use ($customer, $request, $revision, $proposalId, $version) {
            $r = $this->book->lock($customer, $request, $revision, customer: true, replay: true);
            if ($r->status === 'hired') {
                $same = DB::table('tutor_hires as h')->join('proposal_offers as o', 'o.id', 'h.offer_id')
                    ->where('h.request_id', $r->id)->where('h.customer_id', $customer->id)
                    ->where('h.proposal_id', $proposalId)->where('o.version', $version)->exists();
                abort_unless($same, 409);

                return;
            }
            $proposal = $this->book->current($r, $proposalId, $version);
            abort_unless($proposal->side === 'tutor' && $proposal->request_version === $revision, 409);
            $offer = DB::table('proposal_offers')->where('id', $proposal->offer_id)->firstOrFail();
            $this->match->assertEligible($r, $proposal->tutor_id, OfferTerms::decode($offer)['support']);
            $recipients = $this->book->recipients($r);
            DB::table('tutor_hires')->insert([
                'request_id' => $r->id, 'request_version' => $revision, 'proposal_id' => $proposalId, 'offer_id' => $proposal->offer_id,
                'customer_id' => $customer->id, 'tutor_id' => $proposal->tutor_id,
            ]);
            DB::table('tutor_proposals')->where('id', $proposalId)->update([
                'status' => 'selected', 'shortlisted' => false, 'updated_at' => now(),
            ]);
            $this->book->close($r);
            $r->status = 'hired';
            $r->version++;
            $r->save();
            $this->events->record($r, $customer, 'hired', array_values(array_unique([$customer->id, $proposal->tutor_id, ...$recipients])),
                $proposalId, $version);
        }, 3);
    }
}
