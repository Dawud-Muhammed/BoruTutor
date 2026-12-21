<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\AccountCategory;
use App\Models\ParticipationRevision;
use App\Models\User;
use App\Policies\ObservationPolicy;
use App\Policies\RelationshipPolicy;
use App\Services\Participation\Participation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Record-specific prerequisites for later workflows. No permission here initiates a payment or release. */
final readonly class ParticipantAuthority
{
    public function __construct(private TutorEligibility $profiles, private RelationshipPolicy $relationships) {}

    /**
     * @param  array<int,int>  $ids
     * @return list<int>
     */
    public function currentIds(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $eligible = $this->eligibleMembers();
        $members = DB::table('participation_members as m')->selectRaw('1')->whereColumn('m.revision_id', 'r.id');
        $invalid = (clone $members)->where(fn (Builder $q) => $q->whereNotIn('m.user_id', $eligible)
            ->orWhere($this->invalidGroupMember(...))->orWhere($this->invalidFamilyLink(...)));
        $rows = DB::table('participation_revisions as r')->whereIn('r.id', $ids)
            ->leftJoin('study_groups as g', 'g.id', 'r.study_group_id')
            ->leftJoin('family_rosters as f', 'f.id', 'r.family_roster_id')
            ->where(static fn (Builder $q) => $q->where(static fn (Builder $g) => $g->where('g.status', 'active')
                ->whereColumn('g.version', 'r.version')->whereColumn('g.leader_id', 'r.customer_id'))
                ->orWhere(static fn (Builder $f) => $f->whereColumn('f.version', 'r.version')->whereIn('f.guardian_id', $eligible)))
            ->whereExists($members)->whereNotExists($invalid)
            ->pluck('r.tutor_id', 'r.id');
        $tutors = $this->profiles->professionals(array_values(array_unique($rows->all())));

        return array_keys(array_intersect($rows->all(), $tutors));
    }

    /** Shared with tutoring requests before a participation revision has a selected tutor. */
    public function eligibleMembers(): Builder
    {
        return DB::table('users')->where('category', AccountCategory::Member->value)
            ->whereNotNull('mobile')->whereNotNull('mobile_verified_at')->whereNull('suspended_at')->select('id');
    }

    private function invalidGroupMember(Builder $group): void
    {
        $active = DB::table('group_memberships')->selectRaw('1')->where('status', 'active')
            ->whereColumn('study_group_id', 'r.study_group_id')->whereColumn('user_id', 'm.user_id');
        $group->where('r.kind', 'group')->where(fn (Builder $check) => $check
            ->whereNotIn('m.user_id', $this->profiles->groupProfiles()->select('user_id'))->orWhereNotExists($active));
    }

    private function invalidFamilyLink(Builder $family): void
    {
        $link = DB::table('guardian_links')->selectRaw('1')->where('status', 'accepted')
            ->whereColumn('id', 'm.guardian_link_id')->whereColumn('guardian_id', 'f.guardian_id')
            ->whereColumn('learner_id', 'm.user_id');
        $family->where('r.kind', '<>', 'group')->whereNotExists($link);
    }

    /** Provides an explicit blocked outcome to future delivery workflows. */
    public function approvalState(ParticipationRevision $revision): string
    {
        return $this->current($revision) ? 'designated' : 'review_required';
    }

    public function current(ParticipationRevision $revision): bool
    {
        return $this->currentIds([$revision->id]) !== [];
    }

    public function participates(User $actor, ParticipationRevision $revision): bool
    {
        return $this->permits($actor, $revision, 'participate');
    }

    public function permits(User $actor, ParticipationRevision $revision, string $operation): bool
    {
        $member = User::find($actor->id);
        $record = ParticipationRevision::find($revision->id);
        if (! $member || ! $record || ! Participation::member($member) || $member->session_version !== $actor->session_version) {
            return false;
        }
        if ($operation === 'observe') {
            return app(ObservationPolicy::class)->allows($member, $record->id);
        }
        // A later revocation does not transfer or erase a payer's own historical result.
        if ($operation === 'own_payment_result') {
            return $this->relationships->designated($member, $record->payer_id);
        }
        if (! $this->current($record)) {
            return false;
        }

        return match ($operation) {
            'participate' => $record->members()->where('user_id', $member->id)->exists(),
            'request', 'invite_tutor', 'negotiate', 'accept', 'approve', 'dispute' => $this->relationships->designated($member, $record->customer_id),
            'pay' => $this->relationships->designated($member, $record->payer_id),
            default => false,
        };
    }
}
