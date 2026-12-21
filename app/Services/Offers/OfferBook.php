<?php

declare(strict_types=1);

namespace App\Services\Offers;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Policies\ProposalPolicy;
use App\Queries\Requests\RequestAuthority;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class OfferBook
{
    public function __construct(private ProposalPolicy $policy, private RequestAuthority $authority, private TutorMatch $match) {}

    // All proposal writes take the request row first, then the applicable
    // participants and tutor. Independent requests need no global lock.
    public function lock(User $actor, TutoringRequest $request, int $revision, bool $customer = false, bool $replay = false): TutoringRequest
    {
        if (! DB::transactionLevel()) {
            throw new \LogicException('Negotiation writes require a transaction.');
        }
        $r = TutoringRequest::lockForUpdate()->findOrFail($request->id);
        $this->policy->member($actor, true);
        abort_if($customer && ! $this->policy->customer($actor, $r), 403);
        abort_unless($r->revision === $revision && ($r->status === 'open' || ($replay && $r->status === 'hired')), 409);
        $this->authority->assertCurrent($r);

        return $r;
    }

    public function current(TutoringRequest $request, int $proposal, int $version, ?int $tutor = null): stdClass
    {
        $row = DB::table('tutor_proposals as p')
            ->join('proposal_offers as o', fn ($j) => $j->on('o.proposal_id', 'p.id')->on('o.version', 'p.version'))
            ->where('p.request_id', $request->id)->where('p.id', $proposal)->when($tutor, fn ($q) => $q->where('p.tutor_id', $tutor))
            ->select('p.*', 'o.side', 'o.request_version', 'o.id as offer_id', 'o.details')->firstOrFail();
        abort_unless($row->version === $version && $row->status === 'active', 409);

        return $row;
    }

    /** Both invitation paths run under the request lock. A finished proposal
     * cannot be reopened by editing the request or issuing another invitation.
     */
    public function invitationProposal(TutoringRequest $request, int $tutor): ?int
    {
        $proposal = DB::table('tutor_proposals')->where('request_id', $request->id)
            ->where('tutor_id', $tutor)->first(['id', 'status']);
        abort_if($proposal && $proposal->status !== 'active', 409);

        return $proposal?->id;
    }

    public function direct(TutoringRequest $request): void
    {
        if ($request->target_id === null || ! DB::transactionLevel()) {
            throw new \LogicException('Missing direct opportunity.');
        }
        $this->match->assertEligible($request, $request->target_id);
        DB::table('tutor_invitations')->insert(['request_id' => $request->id, 'request_version' => $request->revision,
            'tutor_id' => $request->target_id, 'proposal_id' => $this->invitationProposal($request, $request->target_id)]);
    }

    public function revise(TutoringRequest $request): void
    {
        $this->outstanding($request)->update(['status' => 'superseded', 'updated_at' => now()]);
        DB::table('tutor_proposals')->where('request_id', $request->id)->where('shortlisted', true)->update(['shortlisted' => false]);
        if ($request->target_id !== null) {
            $this->direct($request);
        }
    }

    public function close(TutoringRequest $request): void
    {
        $this->outstanding($request)->update(['status' => 'closed', 'updated_at' => now()]);
        DB::table('tutor_proposals')->where('request_id', $request->id)->where('status', 'active')
            ->update(['status' => 'closed', 'shortlisted' => false, 'updated_at' => now()]);
    }

    /** @return array<int,int> */
    public function recipients(TutoringRequest $request): array
    {
        return $this->outstanding($request)->select('tutor_id')->union(DB::table('tutor_proposals')
            ->where('request_id', $request->id)->where('status', 'active')->select('tutor_id'))->pluck('tutor_id')->all();
    }

    private function outstanding(TutoringRequest $request): Builder
    {
        return DB::table('tutor_invitations')->where('request_id', $request->id)->whereIn('status', ['pending', 'accepted']);
    }
}
