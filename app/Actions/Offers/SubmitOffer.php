<?php

declare(strict_types=1);

namespace App\Actions\Offers;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Policies\ProposalPolicy;
use App\Services\Offers\OfferBook;
use App\Services\Offers\OfferTerms;
use App\Services\Offers\TutorMatch;
use App\Services\Requests\RequestEvents;
use Illuminate\Support\Facades\DB;

final readonly class SubmitOffer
{
    public function __construct(private OfferBook $book, private TutorMatch $match, private ProposalPolicy $policy, private RequestEvents $events) {}

    /** A review validates the same participants and terms as the eventual submission.
     *
     * @param  array<string,mixed>  $terms  Validated single offer, never an overwrite.
     * @return int Total in santim on preview, otherwise proposal ID.
     */
    public function execute(User $actor, TutoringRequest $request, int $revision, ?int $proposalId, int $version, array $terms, bool $preview = false): int
    {
        return DB::transaction(function () use ($actor, $request, $revision, $proposalId, $version, $terms, $preview): int {
            $r = $this->book->lock($actor, $request, $revision);
            $customer = $this->policy->customer($actor, $r);
            $previous = $proposalId ? $this->book->current($r, $proposalId, $version, $customer ? null : $actor->id) : null;
            if ($customer) {
                abort_unless($previous && $previous->side === 'tutor' && $previous->request_version === $revision, 409);
                $tutor = $previous->tutor_id;
            } else {
                $tutor = $actor->id;
            }
            $total = $this->validateTerms($r, $tutor, $terms);
            $key = ['request_id' => $r->id, 'tutor_id' => $tutor];
            $invites = DB::table('tutor_invitations')->where($key)->where('request_version', $revision)->whereIn('status', ['pending', 'accepted']);
            abort_if($r->target_id && ! (clone $invites)->where('status', 'accepted')->exists(), 409);
            if (! $previous) {
                abort_if($version !== 0 || DB::table('tutor_proposals')->where($key)->exists(), 409);
            }
            if ($preview) {
                return $total;
            }
            if (! $previous) {
                $proposalId = DB::table('tutor_proposals')->insertGetId($key + ['version' => 1]);
            } else {
                DB::table('tutor_proposals')->where('id', $proposalId)
                    ->update(['version' => $version + 1, 'shortlisted' => false, 'updated_at' => now()]);
            }
            $offer = DB::table('proposal_offers')->insertGetId($key + [
                'proposal_id' => $proposalId, 'version' => $version + 1, 'request_version' => $revision,
                'side' => $customer ? 'customer' : 'tutor', 'author_id' => $actor->id, 'previous_id' => $previous?->offer_id,
            ] + OfferTerms::encode($terms));
            if (! $customer) {
                $invites->update(['status' => 'accepted', 'proposal_id' => $proposalId, 'updated_at' => now()]);
            }
            $this->events->record($r, $actor, $customer ? 'countered' : ($previous ? 'updated' : 'proposed'),
                [$customer ? $tutor : $r->customer_id], $offer, $version + 1);

            return $proposalId;
        }, 3);
    }

    /** @param array<string,mixed> $terms */
    private function validateTerms(TutoringRequest $request, int $tutor, array $terms): int
    {
        $v = $this->match->requirements($request);
        $this->match->assertEligible($request, $tutor, $terms['support']);
        $support = json_decode($v->support, true, flags: JSON_THROW_ON_ERROR);
        abort_if($terms['format'] !== $v->format || array_diff($support, $terms['support']) ||
            ($terms['per_person'] && $v->learner_count < 2), 422);

        return OfferTerms::total($terms, $v->learner_count);
    }
}
