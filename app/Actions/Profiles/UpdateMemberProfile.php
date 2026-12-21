<?php

declare(strict_types=1);

namespace App\Actions\Profiles;

use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class UpdateMemberProfile
{
    public function __construct(private ProfileLock $lock, private ProfileChanges $changes) {}

    public function execute(User $actor, int $version, ?string $name, ?string $intro): MemberProfile
    {
        return DB::transaction(function () use ($actor, $version, $name, $intro) {
            $profile = $this->lock->forMember($actor, $version);
            $profile->display_name = $name;
            $profile->introduction = $intro;
            if ($profile->isDirty() || $version === 0) {
                $this->changes->record($profile, $profile->isDirty('display_name') ? 'both' : 'basic', true);
            }

            return $profile;
        });
    }
}
