<?php

declare(strict_types=1);

namespace App\Services\Offers;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Queries\Discovery\FindOffers;
use App\Queries\Discovery\TutorOffers;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class TutorMatch
{
    public function __construct(private FindOffers $offers) {}

    public function requirements(TutoringRequest $request): stdClass
    {
        return DB::table('request_revisions')->where('request_id', $request->id)
            ->where('revision', $request->revision)->firstOrFail();
    }

    public function can(TutoringRequest $request, User $tutor): bool
    {
        return $this->ids($request, [$tutor->id]) !== [];
    }

    /** @param array<int,int> $tutorIds
     * @return array<int,int> */
    public function ids(TutoringRequest $request, array $tutorIds): array
    {
        if (! $tutorIds) {
            return [];
        }

        return $this->eligible($request)->whereIn('member_profiles.user_id', $tutorIds)
            ->pluck('member_profiles.user_id')->all();
    }

    /** The advertised method is a preference. Every requested subject/grade,
     * delivery format, teaching language and required capability must match.
     *
     * @param list<string> $extraSupport */
    public function eligible(TutoringRequest $request, array $extraSupport = []): Builder
    {
        $v = $this->requirements($request);
        $required = DB::table('request_requirements as need')->where('need.revision_id', $v->id);
        $missing = TutorOffers::pairs()->whereColumn('ts.grade', 'need.grade')->whereColumn('ts.subject', 'need.subject');
        $support = json_decode($v->support, true, flags: JSON_THROW_ON_ERROR);
        $q = $this->offers->matching([
            'language' => $v->language, 'format' => $v->format, 'area' => $v->area,
            'radius' => 20, 'support' => array_unique([...$support, ...$extraSupport]),
        ], []);

        return $q->whereNotIn('member_profiles.user_id', [$request->customer_id, $request->creator_id, $request->payer_id])
            ->when($request->target_id !== null, fn (Builder $b) => $b->where('member_profiles.user_id', $request->target_id))
            ->whereNotExists((clone $required)->whereColumn('need.user_id', 'member_profiles.user_id'))
            ->whereNotExists($required->whereNotExists($missing));
    }

    /** Serialize with professional review, account suspension and profile edits.
     * @param list<string> $support */
    public function assertEligible(TutoringRequest $request, int $tutor, array $support = []): void
    {
        User::whereKey($tutor)->sharedLock()->firstOrFail();
        abort_unless($this->eligible($request, $support)->where('member_profiles.user_id', $tutor)->exists(), 409);
    }
}
