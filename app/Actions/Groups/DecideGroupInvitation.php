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

final class DecideGroupInvitation
{
    public function execute(User $actor, int $invitationId, string $decision): GroupInvitation
    {
        $result = Participation::write($actor, function (User $fresh) use ($invitationId, $decision): GroupInvitation {
            $groupId = GroupInvitation::select('study_group_id')->findOrFail($invitationId)->study_group_id;
            $group = StudyGroup::lockForUpdate()->findOrFail($groupId);
            $invitation = GroupInvitation::lockForUpdate()->findOrFail($invitationId);
            Gate::forUser($fresh)->authorize('decide', [$group, $invitation, $decision]);

            if ($invitation->status !== 'pending' || $group->status !== 'active') {
                throw FieldMessages::failure('form', 'groups.sgStale');
            }
            $status = match ($decision) {
                'accept' => 'accepted',
                'decline' => 'declined',
                'cancel' => 'cancelled',
                default => throw FieldMessages::failure('form', 'groups.sgInvalid'),
            };
            if ($decision === 'accept') {
                $leader = User::lockForUpdate()->findOrFail($group->leader_id);
                Gate::forUser($fresh)->authorize('join', [$group, $invitation, $leader]);
                if (GroupMembership::where('study_group_id', $group->id)->where('user_id', $fresh->id)->where('status', 'active')->exists()) {
                    throw FieldMessages::failure('form', 'groups.sgStale');
                }
            }
            // A lock wait can cross the expiry time. Check only after holding
            // all required locks, using the same instant for the saved decision.
            $at = now();
            if ($invitation->expire($fresh, $at)) {
                return $invitation;
            }
            $invitation->updated_at = $at;
            $invitation->status = $status;
            $invitation->save();
            if ($status === 'accepted') {
                GroupMembership::join($group, $fresh, $invitation);
                $group->revise($fresh);
            }
            $recipient = $decision === 'cancel' ? $invitation->user_id : $group->leader_id;
            Participation::record($fresh, 'group.'.$status, $invitation->id, $group->version, $recipient ? [$recipient] : []);

            return $invitation;
        });

        // Keep the expiry and its audit event even when the operation was too late.
        if ($result->status === 'expired') {
            throw FieldMessages::failure('form', 'groups.sgExpired');
        }

        return $result;
    }
}
