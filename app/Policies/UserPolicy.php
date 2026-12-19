<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

final class UserPolicy
{
    public function manage(User $actor, User $account): bool
    {
        return $actor->is($account) && $actor->isEligible();
    }
}
