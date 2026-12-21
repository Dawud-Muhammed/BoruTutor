<?php

declare(strict_types=1);

namespace App\Actions\Groups;

use App\Models\GroupMembership;
use App\Models\StudyGroup;
use App\Models\User;
use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ReportParticipantConcern
{
    public function execute(User $actor, int $groupId, string $category, string $description, string $submission, ?int $expectedMembership = null): int
    {
        return Participation::write($actor, function (User $fresh) use ($groupId, $category, $description, $submission, $expectedMembership): int {
            $group = StudyGroup::lockForUpdate()->findOrFail($groupId);
            Gate::forUser($fresh)->authorize('report', $group);
            $membership = GroupMembership::where('study_group_id', $groupId)->where('user_id', $fresh->id)
                ->where('status', 'active')->lockForUpdate()->firstOrFail();

            // Browser submissions must still belong to the original membership.
            // A later rejoin cannot inherit an older form or replay its UUID.
            if ($expectedMembership !== null && $membership->id !== $expectedMembership) {
                throw FieldMessages::failure('form', 'groups.sgStale');
            }
            $existing = DB::table('participant_concerns')->where('submission', $submission)
                ->whereIn('group_membership_id', GroupMembership::where('user_id', $fresh->id)->select('id'))->first();
            if ($existing) {
                if ($existing->group_membership_id !== $membership->id || $existing->category !== $category || Crypt::decryptString($existing->description) !== $description) {
                    throw FieldMessages::failure('form', 'groups.sgStale');
                }

                return $existing->id;
            }
            $id = DB::table('participant_concerns')->insertGetId([
                'group_membership_id' => $membership->id, 'submission' => $submission,
                'category' => $category, 'description' => Crypt::encryptString($description),
            ]);
            Participation::record($fresh, 'concern.reported', $id, $group->version, [$fresh->id]);

            return $id;
        });
    }
}
