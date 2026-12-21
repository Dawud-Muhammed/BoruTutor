<?php

declare(strict_types=1);

namespace App\Actions\Discovery;

use App\Models\User;
use App\Queries\Discovery\FindOffers;
use App\Queries\Discovery\SubjectTerms;
use App\Queries\Discovery\TutorCards;
use Illuminate\Support\Str;

final readonly class SearchTutors
{
    public function __construct(private FindOffers $offers, private TutorCards $cards) {}

    /**
     * @param  array<string,mixed>  $filters  Validated public filters or allowlisted tool arguments.
     * @param  list<string>|null  $only  Restrict a private page or comparison to given public IDs.
     * @return array{tutors:list<array<string,mixed>>,total:int,page:int,last:int}
     */
    public function execute(array $filters = [], ?User $viewer = null, ?array $only = null, int $perPage = 6): array
    {
        $empty = ['tutors' => [], 'total' => 0, 'page' => 1, 'last' => 1];
        // Phase 21 has no approved offer source yet. Professional approval or
        // an inexpensive lesson can never substitute for a voluntary verdict.
        if (! empty($filters['volunteer']) || $only === []) {
            return $empty;
        }
        $subjects = SubjectTerms::subjects($filters['q'] ?? '');
        if (isset($filters['subject'])) {
            if ($subjects && ! in_array($filters['subject'], $subjects, true)) {
                return $empty;
            }
            if ($subjects) {
                unset($filters['q']);
            }
            $subjects = [$filters['subject']];
        }
        $query = $this->offers->matching($filters, $subjects);
        if ($only !== null) {
            if (count($only) > 12 || ! array_all($only, static fn ($id) => Str::isUuid($id))) {
                return $empty;
            }
            $query->whereIn('member_profiles.public_id', $only);
        }
        $page = min(10000, max(1, (int) ($filters['page'] ?? 1)));
        $perPage = min(12, max(1, $perPage));
        $rows = $this->cards->page($query->forPage($page, $perPage), $viewer, $only !== null)->get();
        if ($rows->isEmpty() && $page > 1) {
            $page = 1;
            $rows = $this->cards->page($query->forPage($page, $perPage), $viewer, $only !== null)->get();
        }
        $total = (int) ($rows->first()->total ?? 0);
        $tutors = [];
        foreach ($rows as $row) {
            $tutors[] = $this->cards->present($row, $subjects, $filters['grade'] ?? null);
        }

        return ['tutors' => $tutors, 'total' => $total, 'page' => $page, 'last' => max(1, (int) ceil($total / $perPage))];
    }
}
