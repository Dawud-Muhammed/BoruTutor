<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Support\Arr;

final readonly class PublicTutor
{
    public function __construct(private TutorEligibility $eligibility, private ProfileData $profiles) {}

    /** @return array<string,mixed>|null */
    public function published(string $publicId): ?array
    {
        $profile = $this->eligibility->published($publicId);

        return $profile ? $this->project($profile) : null;
    }

    /** @return array<string,mixed>|null */
    public function preview(User $member): ?array
    {
        $profile = MemberProfile::find($member->id);

        return $profile && $this->eligibility->professional($member) ? $this->project($profile) : null;
    }

    /** @return array<string,mixed>|null */
    private function project(MemberProfile $profile): ?array
    {
        $member = User::query()->select(['id', 'photo_revision'])->find($profile->user_id);
        if (! $member) {
            return null;
        }
        $data = $this->profiles->editor($member, $profile);
        // A change between reads must never combine a prior approval with new fields.
        if (! MemberProfile::whereKey($profile->user_id)->where('version', $profile->version)
            ->whereHas('member', fn ($query) => $query->whereNull('suspended_at')
                ->whereNotNull('mobile')->whereNotNull('mobile_verified_at'))->exists()) {
            return null;
        }
        $public = Arr::only($data, ['version', 'publicId', 'display_name', 'headline', 'biography', 'rate', 'unit',
            'timezone', 'pairs', 'experience', 'availability', ...ProfileData::GROUPS]);
        $public['qualifications'] = array_map(static fn ($q) => Arr::only($q, ['title', 'institution', 'field', 'completed_on']), $data['qualifications']);
        $public['verified'] = true;
        $public['portrait'] = $data['portrait_revision'] !== null
            ? route('portrait.show', [$profile->public_id, $data['portrait_revision']], false) : null;

        return $public;
    }
}
