<?php

declare(strict_types=1);

namespace App\Queries;

use App\Http\Resources\ObservationResource;
use App\Models\ObservationRequest;
use App\Models\User;
use App\Policies\ObservationPolicy;
use App\Queries\Access\Pages;
use App\Services\Participation\Participation;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ObservationInbox
{
    public function __construct(
        private ObservationPolicy $policy,
        private ParticipantAuthority $authority,
    ) {}

    public function pending(User $actor): int
    {
        $open = $this->visible($actor)
            ->where('p.observer_id', '<>', $actor->id)
            ->whereNotNull('o.id')->whereNull('o.cancelled_at')
            ->whereNotExists(DB::table('observation_decisions as d')->selectRaw('1')
                ->whereColumn('d.request_id', 'o.id')
                ->where(static fn (Builder $query) => $query->where('d.participant_id', $actor->id)
                    ->orWhere('d.decision', '<>', 'accepted')))
            ->orderBy('o.id')->select('p.revision_id')->lazy(100);
        $count = 0;
        foreach ($open->chunk(100) as $batch) {
            $ids = array_map('intval', $batch->pluck('revision_id')->values()->all());
            $count += count(array_intersect($ids, $this->authority->currentIds($ids)));
        }

        return $count;
    }

    /** @return array<string,mixed> */
    public function for(User $actor): array
    {
        $page = $this->visible($actor)->orderByDesc('p.revision_id')->orderByDesc('o.id')->paginate(10);
        $current = $this->authority->currentIds(array_column($page->items(), 'revision_id'));
        $requests = ObservationRequest::whereIn('id', array_column($page->items(), 'request_id'))
            ->whereIn('revision_id', $current)->with(['revision.members', 'decisions'])->get()->keyBy('id');

        return Pages::present($page, static function (stdClass $card) use ($actor, $requests, $current): array {
            $request = $requests->get($card->request_id);
            if ($card->name === null || ! in_array($card->revision_id, $current, true)) {
                // Only the participant's own still-open permission is actionable.
                // Do not disclose the observer or whose eligibility changed.
                return $card->withdrawal_id === null ? ['state' => 'unavailable'] : [
                    'state' => 'unavailable', 'requestId' => $card->withdrawal_id, 'revision' => $card->revision_id,
                ];
            }
            if ($card->request_id !== null && (! $request || $request->superseded_at !== null)) {
                return ['state' => 'unavailable'];
            }

            return ObservationResource::present($actor, $card, $request);
        });
    }

    private function visible(User $actor): Builder
    {
        abort_unless(Participation::member($actor), 403);
        $participant = DB::table('observation_requests as o')->select('o.revision_id', 'o.observer_id')
            ->join('participation_revisions as r', 'r.id', 'o.revision_id')
            ->join('guardian_links as l', 'l.id', 'o.guardian_link_id')
            ->where('l.status', 'accepted')
            ->where(static fn (Builder $query) => $query->where('r.tutor_id', $actor->id)
                ->orWhereIn('r.id', DB::table('participation_members')->select('revision_id')->where('user_id', $actor->id)));

        // UNION deduplicates a guardian named on more than one learner in the same family.
        $contexts = $this->policy->links($actor->id)
            ->select('r.id as revision_id', 'l.guardian_id as observer_id')->union($participant);

        $accepted = DB::table('observation_decisions as mine')->select('mine.request_id')
            ->where('mine.participant_id', $actor->id)->where('mine.decision', 'accepted')
            ->whereNotExists(DB::table('observation_decisions as closed')->selectRaw('1')
                ->whereColumn('closed.request_id', 'mine.request_id')->where('closed.decision', '<>', 'accepted'));

        return DB::query()->fromSub($contexts, 'p')
            ->leftJoin('users as u', static fn (JoinClause $join) => $join->on('u.id', 'p.observer_id')
                ->where('u.category', 'member')->whereNull('u.suspended_at')->whereNotNull('u.mobile')->whereNotNull('u.mobile_verified_at'))
            ->join('participation_revisions as r', 'r.id', 'p.revision_id')
            ->leftJoin('observation_requests as o', static fn (JoinClause $join) => $join
                ->on('o.revision_id', 'p.revision_id')->on('o.observer_id', 'p.observer_id'))
            ->leftJoinSub($accepted, 'permission', static fn (JoinClause $join) => $join
                ->on('permission.request_id', '=', 'o.id')->whereNull('o.cancelled_at'))
            ->whereNull('o.superseded_at')
            ->where(static fn (Builder $query) => $query->whereNotNull('u.id')->orWhereNotNull('permission.request_id'))
            ->whereIn('r.id', $this->policy->liveRevisions())
            ->select('p.revision_id', 'p.observer_id', 'r.kind', 'r.tutor_id', 'u.name', 'o.id as request_id', 'permission.request_id as withdrawal_id');
    }
}
