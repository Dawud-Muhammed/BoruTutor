<?php

declare(strict_types=1);

namespace App\Actions\Groups;

use App\Models\GroupInvitation;
use App\Models\GroupMembership;
use App\Models\StudyGroup;
use App\Models\User;
use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\Gate;

final class ChangeGroupMembership
{
    public function execute(User $actor, int $groupId, string $action, int $version, ?int $membershipId = null): void
    {
        Participation::write($actor, function (User $fresh) use ($groupId, $action, $version, $membershipId): void {
            $group = StudyGroup::lockForUpdate()->findOrFail($groupId);
            Gate::forUser($fresh)->authorize('change', [$group, $action]);
            if ($version !== $group->version || $group->status !== 'active') {
                throw FieldMessages::failure('form', 'groups.sgStale');
            }
            $members = GroupMembership::where('study_group_id', $groupId)->where('status', 'active');

            if ($action === 'archive') {
                $group->status = 'archived';
                $group->revise($fresh);
                $this->closeInvitations($fresh, $group);
                Participation::record($fresh, 'group.archived', $groupId, $group->version);
                foreach ($members->where('user_id', '<>', $fresh->id)->select('id', 'user_id')->lazyById(50) as $member) {
                    Participation::notify($member->user_id, 'group.archived', $groupId, $group->version);
                }

                return;
            }
            $member = $members->where('user_id', '<>', $group->leader_id)->lockForUpdate();
            $target = $action === 'leave'
                ? $member->where('user_id', $fresh->id)->firstOrFail()
                : $member->whereKey($membershipId)->firstOrFail();
            $target->status = $action === 'leave' ? 'left' : 'removed';
            $target->save();
            $group->revise($fresh);
            Participation::record($fresh, 'group.'.$target->status, $groupId, $group->version,
                [$action === 'leave' ? $group->leader_id : $target->user_id]);
        });
    }

    private function closeInvitations(User $actor, StudyGroup $group): void
    {
        $pending = GroupInvitation::where('study_group_id', $group->id)->where('status', 'pending')->lockForUpdate();
        foreach ($pending->lazyById(50) as $invitation) {
            if (! $invitation->expire($actor)) {
                $invitation->status = 'cancelled';
                $invitation->save();
                Participation::record($actor, 'group.cancelled', $invitation->id, $group->version,
                    $invitation->user_id ? [$invitation->user_id] : []);
            }
        }
    }
}
