<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\AccountCategory;
use App\Models\User;

final class BookmarkPolicy
{
    public function manage(User $actor): bool
    {
        return $actor->category === AccountCategory::Member && $actor->isEligible();
    }
}
