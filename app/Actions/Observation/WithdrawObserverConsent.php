<?php

declare(strict_types=1);

namespace App\Actions\Observation;

use App\Models\User;
use App\Policies\ObservationPolicy;
use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;

final readonly class WithdrawObserverConsent
{
    public function __construct(private ObservationPolicy $policy) {}

    public function execute(User $participant, int $requestId): void
    {
        Participation::write($participant, function (User $fresh) use ($requestId): void {
            $request = $this->policy->forWithdrawal($fresh, $requestId);
            $previous = $request->decision($fresh->id);
            if ($previous === 'withdrawn') {
                return;
            }
            if ($previous !== 'accepted' || ! in_array($request->outcome(), ['pending', 'approved'], true)) {
                throw FieldMessages::failure('form', 'observation.observationInvalid');
            }

            $request->decisions()->forceCreate(['participant_id' => $fresh->id, 'decision' => 'withdrawn']);
            $host = $request->revision->tutor_id;
            Participation::record($fresh, 'observation.withdrawn', $requestId, $request->revision->version,
                [$request->observer_id, $host], $host);
        });
    }
}
