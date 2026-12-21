<?php

declare(strict_types=1);

namespace App\Queries;

use App\Actions\Groups\CreateStudyGroup;
use App\Http\Resources\StudyGroupResource;
use App\Models\GroupInvitation;
use App\Models\StudyGroup;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final readonly class StudyGroupWorkspace
{
    public function __construct(private TutorEligibility $eligibility, private ProfileData $profiles) {}

    /** @return array<string,mixed> */
    public function index(User $actor): array
    {
        $eligible = $this->eligibility->group($actor);
        $groups = DB::table('group_memberships as mine')->join('study_groups as g', 'g.id', '=', 'mine.study_group_id')
            ->where('mine.user_id', $actor->id)->where('mine.status', 'active')
            ->select('g.id', 'g.name', 'g.version', 'g.status', 'g.grade', 'g.subject', 'g.leader_id')
            ->orderBy('g.status')->orderByDesc('g.id');
        if ($eligible) {
            $groups->selectSub($this->roster()->whereColumn('m.study_group_id', 'g.id')->selectRaw('count(*)'), 'member_count');
        }
        $options = [];
        if ($eligible) {
            $available = $this->profiles->options();
            foreach (CreateStudyGroup::REFERENCES as $field => $reference) {
                $options[$field] = array_values(array_diff($available[$reference], ['areaNationwide']));
            }
        }

        return [
            'eligible' => $eligible, 'options' => $options,
            'groups' => $this->page($groups, 'groupsPage', static fn ($group) => [
                'id' => $group->id, 'name' => $group->name, 'version' => $group->version, 'active' => $group->status === 'active',
                'leader' => $group->leader_id === $actor->id, 'subject' => $group->subject, 'grade' => $group->grade,
                'count' => $group->member_count ?? null,
            ]),
            'incoming' => $this->incoming($actor, $eligible),
        ];
    }

    /** @return array<string,mixed> */
    public function show(User $actor, int $groupId): array
    {
        $group = StudyGroup::findOrFail($groupId);
        Gate::forUser($actor)->authorize('view', $group);
        $leader = $group->leader_id === $actor->id;
        $leaderName = $this->eligibility->groupProfiles()->whereKey($group->leader_id)->value('display_name');
        $active = $group->status === 'active';
        $members = $this->roster()->where('m.study_group_id', $groupId)
            ->select('m.id', 'm.user_id', 'p.display_name')->orderBy('m.id');
        // Show both join and exit times without exposing former members' identities.
        $changes = DB::table('group_memberships')->where('study_group_id', $groupId);
        $joined = (clone $changes)->selectRaw("id,created_at AS event_time,CASE WHEN group_invitation_id IS NULL THEN 'sgCreated' ELSE 'sgAccepted' END AS event");
        $ended = $changes->where('status', '<>', 'active')->selectRaw("id,updated_at AS event_time,CASE WHEN status = 'left' THEN 'sgLeft' ELSE 'sgRemoved' END AS event");
        $history = DB::query()->fromSub($joined->unionAll($ended), 'history')
            ->orderByDesc('event_time')->orderByDesc('id')->orderByDesc('event');
        $mine = DB::table('group_memberships as m')
            ->leftJoin('participant_concerns as c', 'm.id', '=', 'c.group_membership_id')
            ->where('m.study_group_id', $groupId)->where('m.user_id', $actor->id)->where('m.status', 'active')
            ->selectRaw('m.id, max(c.created_at) AS reported_at')->groupBy('m.id')->firstOrFail();

        return [
            'group' => [
                'id' => $group->id, 'version' => $group->version, 'active' => $active, 'leader' => $leader,
                'leaderName' => $leaderName, 'details' => (new StudyGroupResource($group))->resolve(),
                'archivedAt' => $active ? null : $group->updated_at->toIso8601String(),
            ],
            'roster' => $this->page($members, 'rosterPage', static fn ($row) => [
                'id' => $row->id, 'name' => $row->display_name, 'leader' => $row->user_id === $group->leader_id,
                'self' => $row->user_id === $actor->id,
            ]),
            'history' => $this->page($history, 'historyPage', static fn ($row) => [
                'time' => Carbon::parse($row->event_time)->toIso8601String(), 'event' => $row->event,
            ]),
            'unavailable' => $active && $leader ? $this->unavailable($groupId) : null,
            'outgoing' => $leader ? $this->outgoing($groupId) : null,
            'membership' => $mine->id, 'submission' => (string) Str::uuid(),
            'reportedAt' => $mine->reported_at ? Carbon::parse($mine->reported_at)->toIso8601String() : null,
        ];
    }

    /** @return array<string,mixed> */
    private function unavailable(int $groupId): array
    {
        // These memberships block a new revision. Only the leader needs a
        // removal handle, never a name, contact detail or suspension reason.
        $query = DB::table('group_memberships')->where('study_group_id', $groupId)
            ->where('status', 'active')->whereColumn('user_id', '<>', 'leader_id')
            ->whereNotIn('user_id', $this->eligibility->groupProfiles()->select('user_id'))
            ->select('id')->orderBy('id');

        return $this->page($query, 'unavailablePage', static fn ($row) => $row->id);
    }

    private function roster(): Builder
    {
        return DB::table('group_memberships as m')
            ->joinSub($this->eligibility->groupProfiles()->select('user_id', 'display_name'), 'p', 'p.user_id', '=', 'm.user_id')
            ->where('m.status', 'active');
    }

    /** @return array<string,mixed> */
    private function incoming(User $actor, bool $eligible): array
    {
        $now = now();
        $query = DB::table('group_invitations as i')->where('i.user_id', $actor->id)
            ->select('i.id', 'i.status', 'i.expires_at')
            ->orderByRaw("(i.status = 'pending' AND i.expires_at > ?) DESC", [$now])->orderByDesc('i.id');
        // Closed invitations retain a personal status only. Do not fetch
        // group text or leader names for recipients who cannot join.
        if ($eligible) {
            $leaders = $this->eligibility->groupProfiles()->select('user_id', 'display_name');
            $query->leftJoinSub($leaders, 'p', static fn (JoinClause $join) => $join
                ->on('p.user_id', '=', 'i.leader_id')->where('i.status', 'pending')->where('i.expires_at', '>', $now)
                ->where('i.suffix', substr((string) $actor->mobile, -4)))
                ->leftJoin('study_groups as g', static fn (JoinClause $join) => $join
                    ->on('g.id', '=', 'i.study_group_id')->on('g.leader_id', '=', 'p.user_id')->where('g.status', 'active'))
                ->addSelect('i.study_group_id', 'i.recipient_digest', 'p.display_name', 'g.status as group_status',
                    'g.name', 'g.subject', 'g.grade', 'g.language', 'g.area', 'g.format', 'g.objective', 'g.accommodation');
        }

        return $this->page($query, 'incomingPage', static function ($row) use ($eligible, $actor): array {
            $invitation = self::invitation($row);
            $visible = $eligible && $invitation['pending'] && $row->group_status === 'active' && $row->display_name !== null
                && hash_equals($row->recipient_digest, GroupInvitation::recipientDigest($row->study_group_id, (string) $actor->mobile));

            return $invitation + [
                'leaderName' => $visible ? $row->display_name : null,
                'details' => $visible ? (new StudyGroupResource($row))->resolve() : null,
            ];
        });
    }

    /** @return array<string,mixed> */
    private function outgoing(int $groupId): array
    {
        $query = DB::table('group_invitations')->where('study_group_id', $groupId)
            ->select('id', 'status', 'expires_at', 'suffix')->orderByDesc('id');

        return $this->page($query, 'outgoingPage', static fn ($row) => self::invitation($row) + ['suffix' => $row->suffix]);
    }

    /** @return array<string,mixed> */
    private static function invitation(\stdClass $row): array
    {
        $expiry = Carbon::parse($row->expires_at);
        $state = $row->status === 'pending' && ! $expiry->isFuture() ? 'expired' : $row->status;

        return ['id' => $row->id, 'status' => 'sg'.ucfirst($state), 'pending' => $state === 'pending', 'expires' => $expiry->toIso8601String()];
    }

    /** @return array<string,mixed> */
    private function page(Builder $query, string $key, callable $transform): array
    {
        $page = min(max(request()->integer($key, 1), 1), 10000);
        $results = $query->paginate(8, ['*'], $key, $page);

        return ['data' => array_map($transform, $results->items()), 'page' => $page, 'last' => $results->lastPage(), 'total' => $results->total()];
    }
}
