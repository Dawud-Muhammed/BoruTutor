<?php

declare(strict_types=1);

namespace App\Policies;

use App\Data\AgreementState;
use App\Data\BookingPlan;
use App\Models\User;
use App\Queries\Agreements\CommercialTerms;
use App\Queries\Requests\RequestAuthority;
use App\Queries\TutorEligibility;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class BookingPolicy
{
    public function __construct(private ProposalPolicy $members, private RequestAuthority $authority,
        private TutorEligibility $eligibility, private CommercialTerms $commercial) {}

    /** The same live roster scope applies to agenda, details, counts, inbox and assistant. */
    public function visible(User $actor): Builder
    {
        $this->members->member($actor);

        return $this->authority->current()->join('bookings as b', 'b.request_id', 'r.id')
            ->join('agreement_revisions as a', fn ($join) => $join->on('a.request_id', 'b.request_id')->on('a.revision', 'b.revision'))
            ->where('r.status', 'hired')
            ->whereIn('a.tutor_id', $this->eligibility->approvedTutors()->select('member_profiles.user_id'))
            ->where(fn (Builder $q) => $q->where('a.tutor_id', $actor->id)->orWhere('r.customer_id', $actor->id)
                ->orWhere('r.payer_id', $actor->id)
                ->orWhereExists(DB::table('request_requirements as own')->whereColumn('own.revision_id', 'v.id')->where('own.user_id', $actor->id)));
    }

    public function assertUsable(AgreementState $state, BookingPlan $plan): void
    {
        $revision = $plan->revision;
        $free = $revision->total === 0;
        if ($free !== $state->voluntary || $revision->consent_id !== $state->consent?->id) {
            throw new DomainException('bkReview');
        }
        $current = $this->commercial->current($revision->tutor_id, $free);
        if ($current['missing'] || $revision->destination !== ($current['destination']['version'] ?? null)) {
            throw new DomainException('bkReview');
        }
    }

    public static function canCancel(string $status, int $conditions): bool
    {
        return in_array($status, ['reserved', 'voluntary'], true)
            && in_array($conditions, config('scheduling.cancellable_conditions'), true);
    }
}
