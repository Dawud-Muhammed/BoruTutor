<?php

declare(strict_types=1);

namespace App\Queries;

use App\Actions\Discovery\SearchTutors;
use App\Models\User;
use App\Policies\BookmarkPolicy;
use Illuminate\Support\Facades\DB;

final readonly class SavedTutors
{
    public function __construct(private BookmarkPolicy $policy, private SearchTutors $search) {}

    /** @return array<string,mixed> */
    public function for(User $member, int $page = 1): array
    {
        $actor = User::findOrFail($member->id);
        abort_unless($actor->session_version === $member->session_version && $this->policy->manage($actor), 403);
        $saved = DB::table('tutor_bookmarks as b')->where('b.user_id', $member->id)
            ->join('member_profiles as p', 'p.user_id', 'b.tutor_id');
        $total = $saved->count();
        $last = max(1, (int) ceil($total / 6));
        $page = $page > $last ? 1 : max(1, $page);
        $ids = $saved->orderByDesc('b.created_at')->orderBy('b.tutor_id')
            ->forPage($page, 6)->pluck('p.public_id')->all();
        $ids = array_values(array_filter($ids, 'is_string'));
        $results = $this->search->execute([], $actor, $ids);
        $rank = array_flip($ids);
        usort($results['tutors'], static fn ($a, $b) => $rank[$a['publicId']] <=> $rank[$b['publicId']]);

        return [
            'results' => $results,
            'unavailable' => array_values(array_diff($ids, array_column($results['tutors'], 'publicId'))),
            'savedPage' => $page, 'lastPage' => $last,
        ];
    }
}
