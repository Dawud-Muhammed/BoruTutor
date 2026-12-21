<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\GroupInvitation;
use App\Models\GroupMembership;
use App\Models\StudyGroup;
use App\Models\User;
use App\Queries\TutorEligibility;
use App\Services\Participation\Participation;

final readonly class StudyGroupPolicy
{
    public function __construct(private TutorEligibility $eligibility) {}

    public function create(User $actor): bool
    {
        return Participation::member($actor) && $this->eligibility->group($actor);
    }

    public function view(User $actor, StudyGroup $group): bool
    {
        return $this->create($actor) && GroupMembership::where('study_group_id', $group->id)
            ->where('user_id', $actor->id)->where('status', 'active')->exists();
    }

    public function join(User $actor, StudyGroup $group, GroupInvitation $invitation, User $leader): bool
    {
        return $this->decide($actor, $group, $invitation, 'accept') && $invitation->status === 'pending'
            && hash_equals($invitation->recipient_digest, GroupInvitation::recipientDigest($group->id, (string) $actor->mobile))
            && $this->eligibility->group($actor) && $this->lead($leader, $group);
    }

    public function report(User $actor, StudyGroup $group): bool
    {
        return $group->status === 'active' && $this->view($actor, $group);
    }

    public function lead(User $actor, StudyGroup $group): bool
    {
        return $actor->id === $group->leader_id && $group->status === 'active' && $this->view($actor, $group);
    }

    // Leaving and closing an existing group remain available after loss of
    // profile approval. Neither operation conveys new access or leadership.
    public function change(User $actor, StudyGroup $group, string $action): bool
    {
        return Participation::member($actor) && match ($action) {
            'leave' => $actor->id !== $group->leader_id && GroupMembership::where('study_group_id', $group->id)
                ->where('user_id', $actor->id)->where('status', 'active')->exists(),
            'archive' => $actor->id === $group->leader_id,
            'remove' => $this->lead($actor, $group),
            default => false,
        };
    }

    public function decide(User $actor, StudyGroup $group, GroupInvitation $invitation, string $decision): bool
    {
        return Participation::member($actor) && $group->id === $invitation->study_group_id && match ($decision) {
            'cancel' => $actor->id === $invitation->leader_id,
            'accept','decline' => $actor->id === $invitation->user_id,
            default => false,
        };
    }
}
