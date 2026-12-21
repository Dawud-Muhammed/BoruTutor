<?php

declare(strict_types=1);

namespace App\Actions\Bookmarks;

use App\Models\User;
use App\Policies\BookmarkPolicy;
use App\Queries\Work\FindWork;
use Illuminate\Support\Facades\DB;

final readonly class SetRequestBookmark
{
    public function __construct(private BookmarkPolicy $policy, private FindWork $work) {}

    public function execute(User $member, string $publicId, bool $save): void
    {
        DB::transaction(function () use ($member, $publicId, $save): void {
            $actor = $member->lockForAccountChange();
            abort_unless($this->policy->manage($actor), 403);
            $saved = DB::table('request_bookmarks');
            if (! $save) {
                // Removing an unavailable item never requires reading its former public text.
                $saved->where('user_id', $actor->id)->whereIn('request_id', DB::table('tutoring_requests')
                    ->select('id')->where('public_id', $publicId))->delete();

                return;
            }
            $id = $this->work->visible()->where('r.public_id', $publicId)->lock('FOR SHARE OF r')->value('r.id');
            abort_unless($id, 404);
            $saved->insertOrIgnore(['user_id' => $actor->id, 'request_id' => $id]);
        }, 3);
    }
}
