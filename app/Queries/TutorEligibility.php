<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\AccountCategory;
use App\Models\Media;
use App\Models\MemberProfile;
use App\Models\ProfileSubmission;
use App\Models\User;
use App\Queries\Discovery\TutorOffers;
use App\Queries\Scheduling\Availability;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class TutorEligibility
{
    public function __construct(private ProfileData $data) {}

    public function group(User $member): bool
    {
        return $this->groupProfiles()->whereKey($member->id)->exists();
    }

    /** @return Builder<MemberProfile> */
    public function groupProfiles(): Builder
    {
        return $this->approved('basic');
    }

    public function professional(User $member): bool
    {
        $profile = $this->approved('tutor')->whereKey($member->id)->first();

        return $profile !== null && $this->current($profile);
    }

    /**
     * Same approved evidence check for a page of independent arrangements.
     *
     * @param  list<int>  $users
     * @return list<int>
     */
    public function professionals(array $users): array
    {
        $approved = array_values($this->approved('tutor')->whereKey($users)->pluck('user_id')->all());

        return $this->currentEvidence($approved);
    }

    /**
     * Compare current qualifications with approved encrypted snapshots.
     * This does not authorize access without the independent account checks.
     *
     * @param  list<int>  $approved
     * @return list<int>
     */
    public function currentEvidence(array $approved): array
    {
        if (! $approved) {
            return [];
        }
        $claims = ProfileSubmission::where('kind', 'tutor')->where('status', 'approved')
            ->join('review_records as r', 'r.id', 'record_id')->whereIn('r.subject_id', $approved)
            ->get(['r.subject_id', 'snapshot']);
        $qualifications = $this->data->qualificationsByUser($approved);
        $active = Media::whereIn('owner_id', $approved)->where('purpose', 'tutor_evidence')
            ->where('status', 'active')->pluck('owner_id', 'public_id');
        $current = [];
        foreach ($claims as $submission) {
            $owner = (int) $submission->getAttribute('subject_id');
            $details = $qualifications[$owner] ?? [];
            if ($details && $details === $submission->snapshot['qualifications']
                && array_all($details, static fn (array $item) => $active->get($item['evidence_uuid']) === $owner)) {
                $current[] = $owner;
            }
        }

        return $current;
    }

    /** Current professional approval does not require a public listing.
     * @return Builder<MemberProfile> */
    public function approvedTutors(): Builder
    {
        $qualifications = DB::table('tutor_qualifications as q')
            ->whereColumn('q.user_id', 'member_profiles.user_id')->selectRaw('1');
        $invalid = (clone $qualifications)->whereNotExists(DB::table('media as evidence')
            ->whereColumn('evidence.public_id', 'q.evidence_uuid')->whereColumn('evidence.owner_id', 'q.user_id')
            ->where('evidence.purpose', 'tutor_evidence')->where('evidence.status', 'active')->selectRaw('1'));

        return $this->approved('tutor', currentEvidence: true)->whereExists($qualifications)->whereNotExists($invalid);
    }

    /**
     * @param  list<string>  $subjects
     * @param  array<string,mixed>  $filters
     * @return Builder<MemberProfile>
     */
    public function discoverable(array $subjects = [], array $filters = []): Builder
    {
        // A subject/grade or time/format must never match across two rows.
        return $this->approvedTutors()->where('member_profiles.published', true)
            ->whereNotNull('member_profiles.display_name')->whereNotNull('member_profiles.headline')
            ->whereNotNull('member_profiles.biography')->whereNotNull('member_profiles.rate_santim')
            ->whereExists(TutorOffers::pairs($subjects, $filters['grade'] ?? null))->whereExists(Availability::search($filters))
            ->whereExists(TutorOffers::references()->where('v.group_name', 'method'))
            ->whereExists(TutorOffers::references()->where('v.group_name', 'teaching_language'));
    }

    public function permits(User $member, string $operation): bool
    {
        return match ($operation) {
            'discovery','invitation' => $this->visible($member),
            'application','proposal','hire' => $this->professional($member),
            default => false,
        };
    }

    private function visible(User $member): bool
    {
        $profile = $this->approved('tutor')->whereKey($member->id)->where('published', true)->first();

        return $profile !== null && $this->current($profile);
    }

    public function published(string $publicId): ?MemberProfile
    {
        $profile = $this->approved('tutor')->where('public_id', $publicId)->where('published', true)->first();

        return $profile && $this->current($profile) ? $profile : null;
    }

    /** @return Builder<MemberProfile> */
    private function approved(string $kind, bool $currentEvidence = false): Builder
    {
        return MemberProfile::whereHas('member', fn ($member) => $member->where('category', AccountCategory::Member->value)
            ->whereNotNull('mobile')->whereNotNull('mobile_verified_at')->whereNull('suspended_at'))
            ->whereExists(static fn ($query) => $query->selectRaw('1')->from('profile_submissions as s')
                ->join('review_records as r', 'r.id', '=', 's.record_id')
                ->join('profile_decisions as d', 's.id', '=', 'd.submission_id')
                ->when($currentEvidence, fn ($verdict) => $verdict
                    ->join('discovery_approvals as a', 'a.submission_id', 's.id')
                    ->whereColumn('a.member_id', 'r.subject_id'))
                ->whereColumn('r.subject_id', 'member_profiles.user_id')->whereColumn('r.profile_kind', 's.kind')
                ->where('s.kind', $kind)->where('s.status', 'approved')->where('d.decision', 'approved')
                ->whereColumn('d.actor_id', '<>', 'r.subject_id'));
    }

    /** Pending and approved checks use the very same evidence comparison. */
    public function matches(MemberProfile $profile, ProfileSubmission $submission): bool
    {
        $claimed = $submission->snapshot['qualifications'];
        if (! $claimed || $claimed !== $this->data->qualifications($profile->user_id)) {
            return false;
        }

        return Media::where('owner_id', $profile->user_id)->where('purpose', 'tutor_evidence')
            ->where('status', 'active')->whereIn('public_id', array_column($claimed, 'evidence_uuid'))->count() === count($claimed);
    }

    private function current(MemberProfile $profile): bool
    {
        $approved = ProfileSubmission::where('kind', 'tutor')->where('status', 'approved')
            ->whereHas('record', fn ($q) => $q->where('subject_id', $profile->user_id))->first();

        return $approved !== null && $this->matches($profile, $approved);
    }
}
