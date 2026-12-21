<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\GroupInvitation;
use App\Models\GuardianLink;
use App\Models\User;
use App\Queries\Family\LinkedLearners;
use Illuminate\Support\Facades\DB;

final readonly class ParticipationSummary
{
    public function __construct(private TutorEligibility $eligibility, private ObservationInbox $observation) {}

    /** @return array<string,int|bool> */
    public function for(User $member): array
    {
        $eligible = $this->eligibility->group($member);
        $learners = LinkedLearners::for($member)->count();
        $requests = DB::table('guardian_links as l')->where('l.learner_id', $member->id)
            ->join('users as u', 'u.id', 'l.guardian_id')->whereNull('u.suspended_at')->whereNotNull('u.mobile_verified_at')
            ->where('u.category', 'member')->whereNotNull('u.mobile')->where('l.target_hash', GuardianLink::target((string) $member->mobile))
            ->where('l.status', 'pending')->where('l.expires_at', '>', now())->count();
        $groups = $eligible ? DB::table('group_memberships as m')
            ->join('study_groups as g', 'g.id', 'm.study_group_id')
            ->where('m.user_id', $member->id)->where('m.status', 'active')->where('g.status', 'active')->count() : 0;
        $invitations = $eligible ? DB::table('group_invitations as i')
            ->join('study_groups as g', 'g.id', 'i.study_group_id')->where('g.status', 'active')
            ->where('i.user_id', $member->id)->where('i.status', 'pending')->where('i.expires_at', '>', now())
            ->whereIn('g.leader_id', $this->eligibility->groupProfiles()->select('user_id'))
            ->where('i.suffix', substr((string) $member->mobile, -4))
            ->select('i.study_group_id', 'i.recipient_digest')->orderBy('i.id')->lazy(100)
            ->filter(static fn ($row) => hash_equals($row->recipient_digest, GroupInvitation::recipientDigest($row->study_group_id, (string) $member->mobile)))->count() : 0;
        $decisions = $this->observation->pending($member);

        return compact('learners', 'requests', 'groups', 'invitations', 'eligible', 'decisions');
    }
}
