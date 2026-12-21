<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\GuardianLink;
use App\Models\User;
use App\Services\Participation\Participation;

final class GuardianLinkPolicy
{
    public function create(User $actor): bool
    {
        return Participation::member($actor);
    }

    public function change(User $actor, GuardianLink $link, string $operation): bool
    {
        return Participation::member($actor) && match ($operation) {
            'accept','decline' => $link->learner_id === $actor->id,
            'cancel' => $link->guardian_id === $actor->id,
            'revoke' => $link->guardian_id === $actor->id || $link->learner_id === $actor->id,
            default => false,
        };
    }
}
