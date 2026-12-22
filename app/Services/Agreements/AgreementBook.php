<?php

declare(strict_types=1);

namespace App\Services\Agreements;

use App\Data\AgreementState;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Policies\AgreementPolicy;
use App\Queries\Agreements\AgreementEligibility;
use App\Queries\ParticipantAuthority;
use App\Services\Access\Authority;
use App\Services\Offers\TutorMatch;
use App\Services\Participation\Participation;
use Closure;
use Illuminate\Support\Facades\DB;

final readonly class AgreementBook
{
    public function __construct(private Authority $access, private AgreementPolicy $policy, private TutorMatch $match,
        private ParticipantAuthority $participants, private AgreementEligibility $eligibility) {}

    /**
     * Serialize on the selected request before reading the latest revision.
     * Shared policy and account locks exclude eligibility changes, not other agreements.
     *
     * @template T
     *
     * @param  Closure(AgreementState):T  $work
     * @return T
     */
    public function open(User $actor, TutoringRequest $request, ?int $expected, Closure $work, bool $writing = false): mixed
    {
        return $this->access->reviewTransaction(function () use ($actor, $request, $expected, $work, $writing) {
            $r = TutoringRequest::query()->lock($writing || $expected !== null)->findOrFail($request->id);
            $requirements = $this->match->requirements($r);
            if ($requirements->kind !== 'self') {
                Participation::lockRelationships();
            }
            $offer = $this->policy->view($actor, $r, true);
            $latest = DB::table('agreement_revisions')->where('request_id', $r->id)->orderByDesc('revision')->first();
            abort_if($expected !== null && $expected !== ($latest->revision ?? 0), 409);
            if ($latest?->participation_id) {
                abort_unless($this->participants->currentIds([$latest->participation_id]) !== [], 409);
            }
            $active = DB::table('agreement_finalizations')->where('request_id', $r->id)->orderByDesc('edition')->first();
            // Keep a withdrawn grant's version to prevent an obsolete share request
            // from granting access again. Never load its protected contents.
            $grant = DB::table('agreement_consents as c')->where('request_id', $r->id)
                ->leftJoin('agreement_withdrawals as w', 'w.consent_id', 'c.id')
                ->selectRaw('c.id, CASE WHEN w.consent_id IS NULL THEN c.arrangements END AS arrangements')
                ->orderByDesc('c.id')->first();

            return $work(new AgreementState($r, $r->customer_id === $actor->id ? 'customer' : 'tutor',
                $offer, $requirements, $latest, $active, $grant?->arrangements ? $grant : null,
                $grant->id ?? 0, $this->eligibility->voluntary($r->id)));
        });
    }

    /** @param array<string,mixed> $terms */
    public static function upcoming(array $terms): bool
    {
        $first = $terms['lessons'][0];

        return now('Africa/Addis_Ababa')->format('Y-m-d H:i') < $first['date'].' '.$first['time'];
    }

    public function assertUnfunded(AgreementState $state): void
    {
        abort_if($state->active && $this->eligibility->funded($state->request->id), 409);
    }

    public function assertPending(AgreementState $state): void
    {
        $revision = $state->latest?->revision;
        abort_if(! $revision || $revision === $state->active?->revision || DB::table('agreement_responses')
            ->where('request_id', $state->request->id)->where('revision', $revision)->exists(), 409);
    }
}
