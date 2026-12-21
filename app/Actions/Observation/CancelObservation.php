<?php

declare(strict_types=1);

namespace App\Actions\Observation;

use App\Models\User;
use App\Policies\ObservationPolicy;
use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;

final readonly class CancelObservation
{
    public function __construct(private ObservationPolicy $policy) {}

    public function execute(User $observer, int $requestId): void
    {
        Participation::write($observer, function (User $fresh) use ($requestId): void {
            $request = $this->policy->forChange($fresh, $requestId, asObserver: true);
            if ($request->cancelled_at !== null) {
                return;
            }
            if ($request->outcome() !== 'pending') {
                throw FieldMessages::failure('form', 'observation.observationInvalid');
            }
            $request->cancelled_at = now();
            $request->saveOrFail();
            Participation::record($fresh, 'observation.cancelled', $requestId, $request->revision->version, $request->required());
        });
    }
}
