<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ReviewPermission;
use App\Models\ReviewRecord;
use App\Models\User;
use App\Services\Access\Authority;

final readonly class ReviewRecordPolicy
{
    public function __construct(private Authority $access) {}

    public function viewAny(User $actor): bool
    {
        return $this->access->canReview($actor);
    }

    public function view(User $actor, ReviewRecord $record): bool
    {
        return $this->access->reviews($actor)->whereKey($record->id)->exists();
    }

    public function review(User $actor, ReviewRecord $record): bool
    {
        return $this->access->reviews($actor, ReviewPermission::Review->value)->whereKey($record->id)->exists();
    }
}
