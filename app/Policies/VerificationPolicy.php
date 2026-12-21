<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\AccountCategory;
use App\Enums\ReviewPermission;
use App\Models\ProfileSubmission;
use App\Models\User;
use App\Services\Access\Authority;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class VerificationPolicy
{
    public const QUEUES = ['basic' => 'queueProfileApproval', 'tutor' => 'queueTutorCredentials'];

    public function __construct(private Authority $authority) {}

    public function viewAny(User $actor): bool
    {
        return $actor->category === AccountCategory::Staff && $actor->privilegedReady() && (
            $this->authority->queues($actor)->whereIn('name', self::QUEUES)->exists()
            || $this->authority->reviews($actor)->whereNotNull('profile_kind')->exists()
        );
    }

    /** @return Builder<ProfileSubmission> */
    public function scoped(User $actor): Builder
    {
        // Correlate both keys in the same EXISTS so PostgreSQL can join the scoped set once.
        $records = $this->authority->reviews($actor)
            ->select('review_records.id')
            ->whereColumn('review_records.id', 'profile_submissions.record_id')
            ->whereColumn('review_records.profile_kind', 'profile_submissions.kind')
            ->whereIn('subject_id', User::query()->select('id')->where('category', 'member')
                ->whereNull('suspended_at')->whereNotNull('mobile_verified_at')->whereNotNull('mobile'));

        return ProfileSubmission::whereExists($records->toBase());
    }

    public function allows(User $actor, ProfileSubmission $submission, ReviewPermission $ability): bool
    {
        return $this->authority->reviews($actor, $ability->value)
            ->whereKey($submission->record_id)->where('profile_kind', $submission->kind)
            ->whereIn('queue_id', DB::table('review_queues')->select('id')->where('name', self::QUEUES[$submission->kind]))->exists();
    }

    public function decide(User $actor, ProfileSubmission $submission, bool $revoke = false): bool
    {
        if ($revoke && ! $this->allows($actor, $submission, ReviewPermission::Revoke)) {
            return false;
        }
        if ($submission->kind === 'basic') {
            return $this->allows($actor, $submission, ReviewPermission::BasicApproval);
        }

        return $this->allows($actor, $submission, ReviewPermission::TutorCredentials)
            && $this->allows($actor, $submission, ReviewPermission::Evidence);
    }

    public function evidence(User $actor, int $submission, string $uuid): bool
    {
        $item = $this->scoped($actor)->where('kind', 'tutor')->whereIn('status', ['pending', 'approved'])->find($submission);

        return $item && $this->allows($actor, $item, ReviewPermission::Evidence)
            && in_array($uuid, array_column($item->snapshot['qualifications'], 'evidence_uuid'), true);
    }
}
