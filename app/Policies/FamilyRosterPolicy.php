<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\FamilyRoster;
use App\Models\User;
use App\Services\Participation\Participation;

final class FamilyRosterPolicy
{
    public function prepare(User $actor, FamilyRoster $roster): bool
    {
        return Participation::member($actor) && $roster->guardian_id === $actor->id;
    }
}
