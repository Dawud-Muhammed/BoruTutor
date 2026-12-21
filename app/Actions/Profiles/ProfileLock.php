<?php

declare(strict_types=1);

namespace App\Actions\Profiles;

use App\Enums\AccountCategory;
use App\Models\MemberProfile;
use App\Models\User;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\DB;

final class ProfileLock
{
    public function forMember(User $actor, int $version): MemberProfile
    {
        if (! DB::transactionLevel()) {
            throw new \LogicException('Profile changes require a transaction.');
        }
        // All writers, including reviewers and upload handlers, lock the same identity first.
        $member = $actor->lockForAccountChange();
        abort_unless($member->category === AccountCategory::Member, 403);
        $profile = MemberProfile::whereKey($member->id)->lockForUpdate()->first();
        if (! $profile && $version === 0) {
            DB::table('member_profiles')->insert(['user_id' => $member->id]);
            $profile = MemberProfile::findOrFail($member->id);
        }
        if (! $profile || $profile->version !== $version) {
            throw FieldMessages::failure('version', 'verification.vStale');
        }

        return $profile->setRelation('member', $member);
    }
}
