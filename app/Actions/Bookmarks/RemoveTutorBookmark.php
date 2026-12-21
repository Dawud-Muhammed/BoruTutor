<?php

declare(strict_types=1);

namespace App\Actions\Bookmarks;

use App\Models\User;
use App\Policies\BookmarkPolicy;
use Illuminate\Support\Facades\DB;

final readonly class RemoveTutorBookmark
{
    public function __construct(private BookmarkPolicy $policy) {}

    public function execute(User $actor, string $publicId): void
    {
        DB::transaction(function () use ($actor, $publicId): void {
            $member = $actor->lockForAccountChange();
            abort_unless($this->policy->manage($member), 403);
            DB::table('tutor_bookmarks')->where('user_id', $member->id)
                ->whereIn('tutor_id', DB::table('member_profiles')->where('public_id', $publicId)->select('user_id'))->delete();
        });
    }
}
