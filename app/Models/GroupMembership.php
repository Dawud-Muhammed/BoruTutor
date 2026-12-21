<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $study_group_id
 * @property int $leader_id
 * @property int $user_id
 * @property int|null $group_invitation_id
 * @property string $status
 */
final class GroupMembership extends Model
{
    protected $visible = ['id'];

    public static function join(StudyGroup $group, User $member, ?GroupInvitation $invitation = null): self
    {
        $membership = new self;
        $membership->study_group_id = $group->id;
        $membership->user_id = $member->id;
        $membership->leader_id = $group->leader_id;
        $membership->group_invitation_id = $invitation?->id;
        $membership->status = 'active';
        $membership->save();

        return $membership;
    }
}
