<?php

declare(strict_types=1);

namespace App\Queries\Requests;

use App\Data\ServiceAreas;
use App\Models\TutoringRequest;
use App\Queries\ParticipantAuthority;
use App\Queries\TutorEligibility;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class RequestAuthority
{
    public function __construct(private ParticipantAuthority $participants, private TutorEligibility $eligibility) {}

    /** The request and its original teaching requirements must remain supported. */
    private function supported(?Closure $checkMembers = null): Builder
    {
        $active = DB::table('reference_values')->where('active', true)->select('code');
        $requirements = DB::table('request_requirements as req')->whereColumn('req.revision_id', 'v.id');
        $invalid = (clone $requirements)->where(function (Builder $q) use ($active, $checkMembers) {
            $q->whereNotIn('req.subject', $active)->orWhereNotIn('req.grade', $active);
            if ($checkMembers) {
                $checkMembers($q);
            }
        });

        return DB::table('tutoring_requests as r')
            ->join('request_revisions as v', fn ($join) => $join->on('v.request_id', 'r.id')->on('v.revision', 'r.revision'))
            ->whereIn('r.creator_id', $this->participants->eligibleMembers())
            // Phase 7 anchors are all within the Bahir Dar service area.
            // Retiring a single anchor or disabling its region hides those requests.
            ->where(fn (Builder $q) => $q->where('v.format', 'formatOnline')->orWhereIn('v.area', array_keys(ServiceAreas::POINTS)))
            // Resolve the small active catalogue once instead of planning four extra joins per scope.
            ->whereRaw("ARRAY[v.language, v.method, v.format,
                CASE v.format WHEN 'formatOnline' THEN 'areaNationwide' ELSE 'areaBahirDar' END]::text[]
                <@ ARRAY(SELECT code::text FROM reference_values WHERE active)")
            ->whereRaw("v.support <@ COALESCE((SELECT jsonb_agg(code) FROM reference_values WHERE active AND group_name='accommodation'), '[]'::jsonb)")
            ->whereExists($requirements)->whereNotExists($invalid);
    }

    /** Only for existing threads that separately check each original membership. */
    public function revisedGroups(): Builder
    {
        return $this->supported()->where('v.kind', 'group')
            ->whereExists(DB::table('study_groups as sg')->whereColumn('sg.id', 'v.study_group_id')
                ->whereColumn('sg.leader_id', 'r.customer_id')->where('sg.status', 'active')
                ->whereColumn('sg.version', '>', 'v.source_version')
                ->whereIn('sg.leader_id', $this->eligibility->groupProfiles()->select('user_id')));
    }

    /** Shared prerequisite only. Callers must separately constrain status, visibility and viewer. */
    public function current(): Builder
    {
        $link = DB::table('guardian_links as gl')->whereColumn('gl.id', 'req.guardian_link_id')
            ->whereColumn('gl.guardian_id', 'r.creator_id')->whereColumn('gl.learner_id', 'req.user_id')->where('gl.status', 'accepted');
        $group = DB::table('group_memberships as gm')->whereColumn('gm.study_group_id', 'v.study_group_id')
            ->whereColumn('gm.user_id', 'req.user_id')->where('gm.status', 'active');
        $invalid = fn (Builder $query) => $query->orWhereNotIn('req.user_id', $this->participants->eligibleMembers())
            ->orWhere(fn (Builder $q) => $q->whereIn('v.kind', ['linked', 'family'])->whereNotExists($link))
            ->orWhere(fn (Builder $q) => $q->where('v.kind', 'group')->where(fn (Builder $q) => $q->whereNotExists($group)
                ->orWhereNotIn('req.user_id', $this->eligibility->groupProfiles()->select('user_id'))));

        return $this->supported($invalid)
            ->where(fn (Builder $q) => $q->whereIn('v.kind', ['self', 'linked'])
                ->orWhereExists(DB::table('family_rosters as fr')->whereColumn('fr.id', 'v.family_roster_id')
                    ->whereColumn('fr.guardian_id', 'r.creator_id')->whereColumn('fr.version', 'v.source_version')
                    ->whereColumn('fr.customer_id', 'r.customer_id')->whereColumn('fr.payer_id', 'r.payer_id'))
                ->orWhereExists(DB::table('study_groups as sg')->whereColumn('sg.id', 'v.study_group_id')
                    ->whereColumn('sg.leader_id', 'r.customer_id')->whereColumn('sg.version', 'v.source_version')->where('sg.status', 'active')));
    }

    /** Hold the original roster, account and approval rows through the caller's transaction. */
    public function assertCurrent(TutoringRequest $request, bool $lock = true): void
    {
        if ($lock) {
            $row = DB::table('request_revisions')->where('request_id', $request->id)->where('revision', $request->revision)->firstOrFail();
            if ($row->family_roster_id) {
                DB::table('family_rosters')->where('id', $row->family_roster_id)->sharedLock()->firstOrFail();
            }
            if ($row->study_group_id) {
                DB::table('study_groups')->where('id', $row->study_group_id)->sharedLock()->firstOrFail();
            }
            $require = DB::table('request_requirements')->where('revision_id', $row->id)->get();
            $ids = $require->pluck('user_id')->push($request->creator_id)->all();
            DB::table('users')->whereIn('id', $ids)->orderBy('id')->sharedLock()->get('id');
            if ($row->study_group_id) {
                DB::table('group_memberships')->where('study_group_id', $row->study_group_id)->where('status', 'active')->sharedLock()->get('id');
                DB::table('profile_submissions as s')->join('review_records as rr', 'rr.id', 's.record_id')
                    ->whereIn('rr.subject_id', $ids)->where('s.kind', 'basic')->sharedLock()->get('s.id');
            }
            DB::table('guardian_links')->whereIn('id', $require->pluck('guardian_link_id')->filter())->orderBy('id')->sharedLock()->get('id');
            DB::table('reference_values')->where('active', true)->sharedLock()->get('code');
        }
        abort_unless($this->current()->where('r.id', $request->id)->where('v.revision', $request->revision)->exists(), 409);
    }
}
