<?php

declare(strict_types=1);

namespace App\Actions\Observation;

use App\Models\ObservationRequest;
use App\Models\ParticipationRevision;
use App\Models\User;
use App\Policies\ObservationPolicy;
use App\Services\Participation\Participation;

final readonly class RequestObservation
{
    public function __construct(private ObservationPolicy $policy) {}

    public function execute(User $observer, int $revisionId): ObservationRequest
    {
        return Participation::write($observer, function (User $fresh) use ($revisionId): ObservationRequest {
            $revision = ParticipationRevision::with('members')->find($revisionId);
            abort_unless($revision !== null, 403);
            $link = $this->policy->authorizeRequest($fresh, $revision);
            $existing = ObservationRequest::where('revision_id', $revisionId)
                ->where('observer_id', $fresh->id)->lockForUpdate()->first();
            if ($existing) {
                // A second submission cannot reopen a refused or cancelled request.
                return $existing;
            }

            $request = new ObservationRequest;
            $request->forceFill([
                'revision_id' => $revisionId,
                'guardian_link_id' => $link,
                'observer_id' => $fresh->id,
                'purpose' => ObservationRequest::PURPOSE,
            ])->saveOrFail();
            $request->setRelation('revision', $revision);
            Participation::record($fresh, 'observation.requested', $request->id, $revision->version, $request->required());

            return $request;
        });
    }
}
