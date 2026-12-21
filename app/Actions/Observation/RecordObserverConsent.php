<?php

declare(strict_types=1);

namespace App\Actions\Observation;

use App\Models\User;
use App\Policies\ObservationPolicy;
use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;

final readonly class RecordObserverConsent
{
    public function __construct(private ObservationPolicy $policy) {}

    public function execute(User $participant, int $requestId, string $decision): void
    {
        $response = match ($decision) {
            'accept' => 'accepted',
            'decline' => 'declined',
            default => throw FieldMessages::failure('form', 'observation.observationInvalid'),
        };

        Participation::write($participant, function (User $fresh) use ($requestId, $response): void {
            $request = $this->policy->forChange($fresh, $requestId);
            $previous = $request->decision($fresh->id);
            if ($previous === $response) {
                return;
            }
            if ($previous !== null || $request->outcome() !== 'pending') {
                throw FieldMessages::failure('form', 'observation.observationInvalid');
            }

            $event = $request->decisions()->forceCreate(['participant_id' => $fresh->id, 'decision' => $response]);
            $request->decisions->push($event);
            $notify = [$request->observer_id, $request->revision->tutor_id];
            if ($response === 'declined') {
                Participation::record($fresh, 'observation.declined', $requestId, $request->revision->version, $notify);

                return;
            }

            Participation::record($fresh, 'observation.consented', $requestId, $event->id);
            if ($request->outcome() === 'approved') {
                Participation::record($fresh, 'observation.approved', $requestId, $request->revision->version, $notify);
            }
        });
    }
}
