<?php

declare(strict_types=1);

namespace App\Actions\Groups;

use App\Models\GroupInvitation;
use App\Models\GroupMembership;
use App\Models\StudyGroup;
use App\Models\User;
use App\Queries\TutorEligibility;
use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;
use App\Support\MobileNumber;
use Illuminate\Support\Facades\Gate;

final readonly class InviteGroupMember
{
    public function __construct(private TutorEligibility $eligibility) {}

    public function execute(User $leader, int $groupId, string $mobile): ?GroupInvitation
    {
        return Participation::write($leader, function (User $actor) use ($groupId, $mobile): ?GroupInvitation {
            $group = StudyGroup::lockForUpdate()->findOrFail($groupId);
            Gate::forUser($actor)->authorize('lead', $group);
            $number = MobileNumber::requireCanonical($mobile);
            if ($actor->mobile === $number) {
                throw FieldMessages::failure('mobile', 'groups.sgSelf');
            }
            $digest = GroupInvitation::recipientDigest($groupId, $number);
            $sent = GroupInvitation::where('study_group_id', $groupId)->where('recipient_digest', $digest);
            $pending = (clone $sent)->where('status', 'pending')->lockForUpdate()->first();
            if ($pending && ! $pending->expire($actor)) {
                return $pending->user_id === null ? null : $pending;
            }

            // Apply the same cap to matched and unmatched numbers. Cancelling
            // and resending cannot be used to bypass the recipient limit.
            if ($sent->where('created_at', '>', now()->subDay())->count() >= 3) {
                throw FieldMessages::failure('mobile', 'family.familyLimit');
            }

            $member = User::where('mobile', $number)->lockForUpdate()->first();
            if ($member && (! $this->eligibility->group($member) ||
                GroupMembership::where('study_group_id', $groupId)->where('user_id', $member->id)->where('status', 'active')->exists())) {
                $member = null;
            }
            if ($member) {
                $earlier = GroupInvitation::where('study_group_id', $groupId)->where('status', 'pending')
                    ->where('user_id', $member->id)->lockForUpdate()->first();
                if ($earlier && ! $earlier->expire($actor)) {
                    // A matching digest was already handled above. This account
                    // has since verified a different number. Never retarget a receipt.
                    $earlier->status = 'cancelled';
                    $earlier->save();
                    Participation::record($actor, 'group.cancelled', $earlier->id, $group->version, [$member->id]);
                }
            }

            // Keep the sender's own masked receipt indistinguishable for unknown,
            // unavailable or already joined numbers. Only a bound user can respond.
            $invitation = new GroupInvitation;
            $invitation->study_group_id = $groupId;
            $invitation->leader_id = $actor->id;
            $invitation->user_id = $member?->id;
            $invitation->suffix = substr($number, -4);
            $invitation->recipient_digest = $digest;
            $invitation->expires_at = now()->addDays(7);
            $invitation->status = 'pending';
            $invitation->save();
            Participation::record($actor, 'group.invited', $invitation->id, $group->version, $member ? [$member->id] : []);

            return $member ? $invitation : null;
        });
    }
}
