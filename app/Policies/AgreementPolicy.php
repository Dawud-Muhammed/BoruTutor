<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Queries\Requests\RequestAuthority;
use App\Services\Offers\OfferTerms;
use App\Services\Offers\TutorMatch;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class AgreementPolicy
{
    public function __construct(private ProposalPolicy $members, private RequestAuthority $authority, private TutorMatch $match) {}

    /** Resolve the selected offer through the immutable hire. Neither a payer nor a privileged account inherits this right. */
    public function view(User $actor, TutoringRequest $r, bool $lock = false): stdClass
    {
        $this->members->member($actor, $lock);
        abort_unless($r->status === 'hired', 404);
        $offer = DB::table('tutor_hires as h')->join('proposal_offers as o', 'o.id', 'h.offer_id')
            ->join('tutor_proposals as p', 'p.id', 'h.proposal_id')
            ->where('h.request_id', $r->id)->where('h.customer_id', $r->customer_id)
            ->where('h.request_version', $r->revision)->where('p.status', 'selected')
            ->whereColumn('p.version', 'o.version')->where('o.side', 'tutor')
            ->when($actor->id !== $r->customer_id, fn ($q) => $q->where('h.tutor_id', $actor->id))
            ->first(['o.*']);
        abort_unless($offer !== null, 404);
        $this->authority->assertCurrent($r, $lock);
        $this->match->assertEligible($r, $offer->tutor_id, OfferTerms::decode($offer)['support']);

        return $offer;
    }
}
