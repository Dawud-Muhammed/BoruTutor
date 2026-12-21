<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Queries\TutorEligibility;
use App\Services\Participation\Participation;

final readonly class PayoutDestinationPolicy
{
    public function __construct(private TutorEligibility $eligibility) {}

    public function manage(User $actor): bool
    {
        return Participation::member($actor) && $this->eligibility->professional($actor);
    }
}
