<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\AccountCategory;
use App\Models\Media;
use App\Models\User;

final class MediaPolicy
{
    public function create(User $actor): bool
    {
        return $actor->isEligible() && (! $actor->isPrivileged() || $actor->privilegedReady());
    }

    public function manageBranding(User $actor): bool
    {
        return $actor->category === AccountCategory::Owner && $actor->privilegedReady();
    }

    public function attachEvidence(User $actor): bool
    {
        return $actor->category === AccountCategory::Member && $actor->isEligible();
    }

    public function view(User $actor, Media $media): bool
    {
        return $this->create($actor) && $media->owner_id === $actor->id
            && $actor->photo_uuid === $media->public_id && $media->status === 'active'
            && $media->purpose === 'profile_photo' && $media->visibility === 'private';
    }
}
