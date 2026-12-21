<?php

declare(strict_types=1);

namespace App\Queries\Work;

use App\Models\User;
use App\Policies\BookmarkPolicy;
use Illuminate\Support\Facades\DB;

final readonly class SavedWork
{
    public function __construct(private BookmarkPolicy $policy, private FindWork $work) {}

    /** @return array<string,mixed> */
    public function for(User $member, int $page = 1): array
    {
        $actor = User::findOrFail($member->id);
        abort_unless($actor->session_version === $member->session_version && $this->policy->manage($actor), 403);
        $saved = DB::table('request_bookmarks as b')->where('b.user_id', $actor->id)
            ->join('tutoring_requests as r', 'r.id', 'b.request_id');
        $last = max(1, (int) ceil($saved->count() / 6));
        $page = $page > $last ? 1 : max(1, $page);
        $ids = $saved->orderByDesc('b.created_at')->orderBy('b.request_id')->forPage($page, 6)->pluck('r.public_id')->all();
        $visible = $this->work->visible()->whereIn('r.public_id', $ids);
        $cards = array_column($this->work->cards($visible, $actor), null, 'publicId');
        $items = array_map(static fn ($id) => $cards[$id] ?? ['publicId' => $id], $ids);

        return compact('items', 'page', 'last');
    }
}
