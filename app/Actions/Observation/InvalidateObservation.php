<?php

declare(strict_types=1);

namespace App\Actions\Observation;

use App\Models\ObservationRequest;
use App\Models\ParticipationRevision;
use App\Models\User;
use App\Services\Participation\Participation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Invoked inside the same participation transaction that changes the link or roster. */
final class InvalidateObservation
{
    public function forGroup(User $actor, int $groupId): void
    {
        $old = ParticipationRevision::select('participation_revisions.id')
            ->join('study_groups as g', 'g.id', 'participation_revisions.study_group_id')
            ->where('g.id', $groupId)->whereColumn('participation_revisions.version', '<', 'g.version');
        $this->close($actor, ObservationRequest::whereIn('revision_id', $old));
    }

    public function forFamily(User $actor, int $rosterId): void
    {
        $old = ParticipationRevision::select('participation_revisions.id')
            ->join('family_rosters as f', 'f.id', 'participation_revisions.family_roster_id')
            ->where('f.id', $rosterId)->where('f.guardian_id', $actor->id)
            ->whereColumn('participation_revisions.version', '<', 'f.version');
        $this->close($actor, ObservationRequest::whereIn('revision_id', $old));
    }

    public function forLink(User $actor, int $linkId): void
    {
        $revoked = DB::table('guardian_links')->where('id', $linkId)->where('status', 'revoked')
            ->where(static fn ($query) => $query->where('guardian_id', $actor->id)->orWhere('learner_id', $actor->id));
        abort_unless($revoked->exists(), 403);
        // A family depends on every frozen guardian link. A group has independent observers.
        $family = DB::table('participation_members as m')->select('m.revision_id')
            ->join('participation_revisions as r', 'r.id', 'm.revision_id')
            ->whereNotNull('r.family_roster_id')->where('m.guardian_link_id', $linkId);
        $this->close($actor, ObservationRequest::where(static fn (Builder $query) => $query
            ->where('guardian_link_id', $linkId)->orWhereIn('revision_id', $family)));
    }

    /** @param Builder<ObservationRequest> $requests */
    private function close(User $actor, Builder $requests): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Observation changes must share the source transaction.');
        }
        $open = $requests->whereNull('cancelled_at')->whereNull('superseded_at')
            ->whereDoesntHave('decisions', static fn (Builder $query) => $query->where('decision', '<>', 'accepted'))
            ->with('revision')->lockForUpdate()->lazyById(50);
        foreach ($open as $request) {
            $request->superseded_at = now();
            $request->saveOrFail();
            Participation::record($actor, 'observation.superseded', $request->id, $request->revision->version,
                [$request->observer_id, $request->revision->tutor_id]);
        }
    }
}
