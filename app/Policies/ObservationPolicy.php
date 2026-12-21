<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ObservationRequest;
use App\Models\ParticipationRevision;
use App\Models\User;
use App\Queries\ParticipantAuthority;
use App\Services\Participation\Participation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class ObservationPolicy
{
    public function __construct(
        private ParticipantAuthority $authority,
        private RelationshipPolicy $relationships,
    ) {}

    /** Shared request lock serializes this check with withdrawals, even before the decision row exists. */
    public function allows(User $observer, int $revisionId): bool
    {
        return DB::transaction(function () use ($observer, $revisionId): bool {
            $request = ObservationRequest::where('revision_id', $revisionId)->where('observer_id', $observer->id)
                ->with(['revision.members', 'decisions'])->sharedLock()->first();
            if (! $request || $request->purpose !== ObservationRequest::PURPOSE) {
                return false;
            }

            $fresh = User::find($observer->id);

            return $fresh && $observer->session_version === $fresh->session_version
                && $this->relationships->observe($fresh, $request->observer_id,
                    $this->linkValid($request), $request->outcome() === 'approved')
                && $this->authority->current($request->revision);
        });
    }

    /** Only an external guardian named by an exact frozen learner link can ask. */
    public function links(int $observerId): Builder
    {
        return DB::table('guardian_links as l')
            ->join('participation_members as m', 'm.guardian_link_id', 'l.id')
            ->join('participation_revisions as r', 'r.id', 'm.revision_id')
            ->whereColumn('l.learner_id', 'm.user_id')
            ->where('l.status', 'accepted')->where('l.guardian_id', $observerId)
            ->where('r.tutor_id', '<>', $observerId)
            ->whereNotExists(static fn (Builder $query): Builder => $query->selectRaw('1')
                ->from('participation_members as self')->whereColumn('self.revision_id', 'r.id')
                ->where('self.user_id', $observerId));
    }

    public function authorizeRequest(User $observer, ParticipationRevision $revision): int
    {
        $linkId = $this->links($observer->id)->where('r.id', $revision->id)->orderBy('l.id')->value('l.id');
        abort_unless($linkId !== null, 403);
        $this->lockAccounts($observer->id, $revision);

        return (int) $linkId;
    }

    /** Call under Participation::write. Take the write lock before reading the decision history. */
    public function forChange(User $actor, int $id, bool $asObserver = false): ObservationRequest
    {
        $request = $this->lockedRequest($actor, $id, $asObserver);
        $this->lockAccounts($request->observer_id, $request->revision);

        return $request;
    }

    /** A participant can end their own permission even while another account is suspended. */
    public function forWithdrawal(User $actor, int $id): ObservationRequest
    {
        $request = $this->lockedRequest($actor, $id, false);
        abort_unless($request->superseded_at === null && $this->liveRevisions()->where('r.id', $request->revision_id)->exists(), 403);

        return $request;
    }

    private function lockedRequest(User $actor, int $id, bool $asObserver): ObservationRequest
    {
        $request = ObservationRequest::with(['revision.members', 'decisions'])->lockForUpdate()->find($id);
        abort_unless($request && $request->purpose === ObservationRequest::PURPOSE, 403);
        abort_unless($asObserver ? $actor->id === $request->observer_id : in_array($actor->id, $request->required(), true), 403);
        abort_unless($this->linkValid($request), 403);

        return $request;
    }

    /** Structural validity for withdrawal only. New consent and observation require full eligibility. */
    public function liveRevisions(): Builder
    {
        $revoked = DB::table('participation_members as m')->selectRaw('1')
            ->join('guardian_links as l', 'l.id', 'm.guardian_link_id')
            ->whereColumn('m.revision_id', 'r.id')->where('l.status', '<>', 'accepted');

        return DB::table('participation_revisions as r')->select('r.id')
            ->where(static fn (Builder $query) => $query
                ->whereExists(DB::table('family_rosters as f')->selectRaw('1')
                    ->whereColumn('f.id', 'r.family_roster_id')->whereColumn('f.version', 'r.version')
                    ->whereNotExists($revoked))
                ->orWhereExists(DB::table('study_groups as g')->selectRaw('1')
                    ->whereColumn('g.id', 'r.study_group_id')->whereColumn('g.version', 'r.version')->where('g.status', 'active')));
    }

    private function linkValid(ObservationRequest $request): bool
    {
        return $this->links($request->observer_id)->where('r.id', $request->revision_id)
            ->where('l.id', $request->guardian_link_id)->exists();
    }

    private function lockAccounts(int $observerId, ParticipationRevision $revision): void
    {
        $accounts = User::whereIn('id', [$observerId, $revision->tutor_id, ...$revision->members->pluck('user_id')])
            ->orderBy('id')->lockForUpdate()->get();
        abort_unless($accounts->every(Participation::member(...)) && $this->authority->current($revision), 403);
    }
}
