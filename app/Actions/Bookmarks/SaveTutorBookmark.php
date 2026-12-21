<?php

declare(strict_types=1);

namespace App\Actions\Bookmarks;

use App\Models\User;
use App\Policies\BookmarkPolicy;
use App\Queries\TutorEligibility;
use Illuminate\Support\Facades\DB;

final readonly class SaveTutorBookmark
{
    public function __construct(private BookmarkPolicy $policy, private TutorEligibility $eligibility) {}

    public function execute(User $actor, string $publicId): void
    {
        DB::transaction(function () use ($actor, $publicId): void {
            $member = $actor->lockForAccountChange();
            abort_unless($this->policy->manage($member), 403);
            $tutor = $this->eligibility->discoverable()->where('public_id', $publicId)->sharedLock()->firstOrFail(['user_id']);
            DB::table('tutor_bookmarks')->insertOrIgnore(['user_id' => $member->id, 'tutor_id' => $tutor->user_id]);
        }, 3);
    }
}
