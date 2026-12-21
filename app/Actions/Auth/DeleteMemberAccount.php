<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Jobs\PrunePhoto;
use App\Models\User;
use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;
use App\Support\SecurityLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class DeleteMemberAccount
{
    public function execute(User $actor): void
    {
        if ($actor->isPrivileged()) {
            throw new AuthorizationException;
        }

        // Order account deletion with invitation acceptance and roster freezes.
        Participation::write($actor, function (User $user) use ($actor): void {
            if (! $actor->can('manage', $user)) {
                throw new AuthorizationException;
            }
            if ($this->hasProtectedHistory($user->id)) {
                throw FieldMessages::failure('password', 'family.familyDeleteBlocked');
            }
            DB::table('sessions')->where('user_id', $user->id)->delete();
            SecurityLog::record('account.deleted', $user->id);
            if ($user->photo_uuid) {
                PrunePhoto::dispatch($user->photo_uuid);
            }
            $user->delete();
        });
    }

    private function hasProtectedHistory(int $id): bool
    {
        // Incoming invitations that never became relationships detach on deletion.
        // Family roles and observer consent depend on these preserved links,
        // study-group memberships, or a tutor's sealed participation record.
        return DB::table('guardian_links')->where('guardian_id', $id)
            ->orWhere(fn ($row) => $row->where('learner_id', $id)->whereNotNull('accepted_at'))->exists()
            || DB::table('group_memberships')->where('user_id', $id)->exists()
            || DB::table('participation_revisions')->where('tutor_id', $id)->exists()
            || DB::table('tutoring_requests')->where('creator_id', $id)->orWhere('target_id', $id)->exists()
            || DB::table('tutor_proposals')->where('tutor_id', $id)->exists()
            || DB::table('tutor_invitations')->where('tutor_id', $id)->exists();
    }
}
