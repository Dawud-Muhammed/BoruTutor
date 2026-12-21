<?php

declare(strict_types=1);

namespace App\Actions\Profiles;

use App\Models\MemberProfile;
use App\Models\ProfileSubmission;
use App\Services\Access\AccessAudit;
use App\Services\Profiles\VerificationHistory;

final readonly class ProfileChanges
{
    public function __construct(private VerificationHistory $history, private AccessAudit $audit) {}

    /** Called while the member and profile are locked. A pending snapshot is never silently edited. */
    public function record(MemberProfile $profile, string $kind, bool $material): void
    {
        $affected = $kind === 'both' ? ['basic', 'tutor'] : [$kind];
        $active = ProfileSubmission::whereHas('record', fn ($query) => $query->where('subject_id', $profile->user_id))
            ->whereIn('kind', $affected)->whereIn('status', $material ? ['pending', 'approved'] : ['pending'])
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($active as $submission) {
            $this->history->record($profile->member, $submission, 'invalidated');
        }
        if ($kind !== 'basic') {
            $profile->published = false;
        }
        $profile->version++;
        $profile->save();
        $this->audit->record($profile->member, 'profile.saved', 'profile', $profile->user_id, after: ['version' => $profile->version]);
    }
}
