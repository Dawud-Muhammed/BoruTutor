<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\Activity;
use App\Models\User;

interface ActivitySource
{
    /** @return iterable<Activity> Only current, accepted relationships or verified eligibility. */
    public function available(User $member): iterable;
}
