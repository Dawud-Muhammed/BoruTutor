<?php

declare(strict_types=1);

namespace App\Queries\Messaging;

use App\Queries\Requests\RequestAuthority;
use App\Queries\TutorEligibility;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** The three source records have different identifiers, lifecycle and revision rules. */
final readonly class ConversationSources
{
    public function __construct(private RequestAuthority $requests, private TutorEligibility $tutors) {}

    private function invitations(): Builder
    {
        return DB::table('tutor_invitations as i')
            ->leftJoin('conversations as t', 't.invitation_id', 'i.id')
            ->whereIn('i.status', ['pending', 'accepted', 'closed'])
            ->whereNotExists(DB::table('tutor_proposals as declined')->whereColumn('declined.id', 'i.proposal_id')
                ->whereIn('declined.status', ['withdrawn', 'declined']))
            ->selectRaw("'invitation' AS source, i.id AS source_id, i.id::text AS context,
                i.request_id, i.request_version, i.tutor_id, i.status <> 'closed' AS active, t.id AS conversation_id");
    }

    private function proposals(): Builder
    {
        return DB::table('tutor_proposals as p')
            ->join('proposal_offers as o', fn ($j) => $j->on('o.proposal_id', 'p.id')->on('o.version', 'p.version'))
            ->leftJoin('conversations as t', 't.proposal_id', 'p.id')
            ->whereIn('p.status', ['active', 'closed', 'selected'])
            ->selectRaw("'proposal' AS source, p.id AS source_id, p.id::text AS context,
                p.request_id, o.request_version, p.tutor_id, p.status='active' AS active, t.id AS conversation_id");
    }

    private function bookings(): Builder
    {
        return DB::table('bookings as b')
            ->join('tutor_hires as h', 'h.request_id', 'b.request_id')
            ->join('agreement_revisions as a', fn ($j) => $j->on('a.request_id', 'b.request_id')->on('a.revision', 'b.revision'))
            ->leftJoin('conversations as t', 't.booking_id', 'b.id')
            ->whereIn('b.status', ['confirmed', 'voluntary'])
            ->whereNotExists(DB::table('agreement_withdrawals as w')->whereColumn('w.consent_id', 'a.consent_id'))
            ->selectRaw("'booking' AS source, b.id AS source_id, b.public_id::text AS context,
                b.request_id, h.request_version, h.tutor_id, true AS active, t.id AS conversation_id");
    }

    public function eligible(?string $source = null, bool $existing = false): Builder
    {
        $business = match ($source) {
            'invitation' => $this->invitations(),
            'proposal' => $this->proposals(),
            'booking' => $this->bookings(),
            null => $this->invitations()->unionAll($this->proposals())->unionAll($this->bookings()),
            default => abort(404),
        };
        // Each source has one tutor and one request. Keep those indexed lookups
        // separate so PostgreSQL need not reorder all the approval and roster joins.
        $teacher = $this->tutors->approvedTutors()->whereColumn('member_profiles.user_id', 'src.tutor_id')
            ->select('member_profiles.display_name')->limit(1);
        $current = $this->requests->current()->whereColumn('r.id', 'src.request_id')->select('r.id')->limit(1);
        $rows = DB::query()->fromSub($business, 'src')
            ->join('tutoring_requests as r', fn ($j) => $j->on('r.id', 'src.request_id')->on('r.revision', 'src.request_version'))
            ->join('request_revisions as v', fn ($j) => $j->on('v.request_id', 'r.id')->on('v.revision', 'r.revision'))
            ->joinLateral($teacher, 'teacher')
            ->whereRaw("((src.source='booking' AND r.status='hired') OR (src.source<>'booking' AND r.status IN ('open','closed','hired')))")
            ->selectRaw("src.*, r.customer_id, v.kind AS arrangement, v.study_group_id, v.family_roster_id, v.id AS roster,
                v.title, teacher.display_name, CASE WHEN src.source <> 'booking' THEN src.source
                WHEN v.kind IN ('self','linked') THEN 'individual' ELSE v.kind END AS kind,
                (src.active AND (src.source='booking' OR r.status='open')) AS can_send");

        if (! $existing) {
            return $rows->joinLateral($current, 'intact')
                ->where('src.active', true)->whereRaw("(src.source='booking' OR r.status='open')");
        }

        // A changed group freezes the agreement and booking screens. Surviving
        // original memberships keep their established communication only.
        return $rows->leftJoinLateral($current, 'intact')
            ->whereNotNull('src.conversation_id')
            ->where(fn (Builder $q) => $q->whereNotNull('intact.id')->orWhere(fn (Builder $group) => $group
                ->where('src.source', 'booking')->where('v.kind', 'group')
                ->whereExists($this->requests->revisedGroups()->whereColumn('r.id', 'src.request_id'))));
    }

    public function members(): Builder
    {
        return $this->eligible(existing: true)
            ->join('conversation_participants as cp', 'cp.conversation_id', 'src.conversation_id')
            ->where(fn (Builder $q) => $q->whereNull('cp.group_membership_id')->orWhereExists(
                DB::table('group_memberships as gm')->whereColumn('gm.id', 'cp.group_membership_id')
                    ->whereColumn('gm.user_id', 'cp.user_id')->whereColumn('gm.study_group_id', 'v.study_group_id')
                    ->where('gm.status', 'active')->whereIn('gm.user_id', $this->tutors->groupProfiles()->select('user_id'))));
    }

    public static function link(Builder $query): Builder
    {
        return $query->selectRaw("CASE WHEN intact.id IS NULL THEN NULL
            WHEN src.source='booking' THEN '/bookings/' || src.context
            ELSE '/requests/' || r.public_id::text || '/proposals' END AS link");
    }
}
