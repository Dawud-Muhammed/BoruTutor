<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\AccountCategory;
use App\Models\User;

/**
 * Necessary relationship checks. Future policies must also check the actual
 * record's state and terms. Never build this evidence from a submitted form.
 */
final class RelationshipPolicy
{
    public function designated(User $actor, ?int $designatedId): bool
    {
        return $actor->category === AccountCategory::Member && $actor->isEligible() && $actor->id === $designatedId;
    }

    public function hire(User $actor, int $customerId, int $professionalId, bool $verified): bool
    {
        return $verified && $professionalId !== $actor->id && $this->designated($actor, $customerId);
    }

    public function confirmDelivery(User $actor, ?int $approverId, int $providerId, bool $awaitingApproval): bool
    {
        return $awaitingApproval && $providerId !== $actor->id && $this->designated($actor, $approverId);
    }

    public function observe(User $actor, int $guardianId, bool $linkAccepted, bool $allConsented): bool
    {
        return $linkAccepted && $allConsented && $this->designated($actor, $guardianId);
    }

    /** @param list<int> $acceptedIds */
    public function participate(User $actor, array $acceptedIds): bool
    {
        return $this->designated($actor, $actor->id) && in_array($actor->id, $acceptedIds, true);
    }

    public function accessPurchase(User $actor, int $buyerId, bool $entitled): bool
    {
        return $entitled && $this->designated($actor, $buyerId);
    }

    /**
     * @param  list<int>  $proposed
     * @param  list<int>  $accepted
     */
    public function agreeRoster(User $actor, int $leaderId, array $proposed, array $accepted, bool $frozen): bool
    {
        return ! $frozen && $proposed !== [] && $this->designated($actor, $leaderId)
            && count(array_unique($proposed)) === count($proposed)
            && array_all($proposed, static fn (int $id): bool => in_array($id, $accepted, true));
    }

    public function proposeTerms(User $actor, int $tutorId, bool $qualified, bool $frozen): bool
    {
        return $qualified && ! $frozen && $this->designated($actor, $tutorId);
    }

    // These transitions require independent evidence and have no user-initiated path.
    public function grantEntitlement(User $actor): bool
    {
        return false;
    }

    public function redirectPendingPayout(User $actor): bool
    {
        return false;
    }

    public function settle(User $actor): bool
    {
        return false;
    }

    public function publish(User $actor): bool
    {
        return false;
    }
}
