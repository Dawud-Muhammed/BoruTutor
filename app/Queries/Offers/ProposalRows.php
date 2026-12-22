<?php

declare(strict_types=1);

namespace App\Queries\Offers;

use App\Actions\Discovery\SearchTutors;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Queries\Messaging\ConversationContexts;
use App\Queries\TutorEligibility;
use App\Services\Offers\OfferTerms;
use App\Services\Offers\TutorMatch;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

final readonly class ProposalRows
{
    public function __construct(private SearchTutors $search, private TutorMatch $match, private TutorEligibility $eligible, private ConversationContexts $conversations) {}

    /** @param array<int,int> $ids
     * @return array<int,string> */
    public function names(array $ids): array
    {
        return $ids ? $this->eligible->discoverable()->whereKey($ids)->pluck('display_name', 'user_id')->all() : [];
    }

    /** @param array<string,mixed> $filters
     * @return array<string,mixed> */
    public function for(User $actor, TutoringRequest $r, bool $customer, array $filters): array
    {
        $q = DB::table('tutor_proposals')->where('request_id', $r->id);
        if (! $customer) {
            $q->where('tutor_id', $actor->id);
        } elseif (! empty($filters['compare'])) {
            $q->whereIn('id', $filters['compare']);
        } elseif (! empty($filters['shortlist'])) {
            $q->where('shortlisted', true);
        }
        $direction = ($filters['sort'] ?? '') === 'oldest' ? 'asc' : 'desc';
        $page = $q->orderByRaw("CASE WHEN status='selected' THEN 0 ELSE 1 END")
            ->orderBy('updated_at', $direction)->orderBy('id', $direction)->paginate(9, ['*'], 'page', $filters['page'] ?? 1);
        $list = $page->getCollection();
        abort_if(! empty($filters['compare']) && $list->count() !== count($filters['compare']), 404);
        $ids = $list->pluck('tutor_id')->all();
        $matches = $this->match->ids($r, $ids);
        $publicIds = DB::table('member_profiles')->whereIn('user_id', $ids)->pluck('public_id', 'user_id');
        $profiles = array_column($this->search->execute([], null, array_values($publicIds->all()), 12)['tutors'], null, 'publicId');
        $proposals = $list->pluck('id')->all();
        $history = $this->history($proposals);
        $actions = $this->conversations->actions($actor, 'proposal', $proposals);
        $items = [];
        foreach ($list as $proposal) {
            $profile = $profiles[$publicIds[$proposal->tutor_id] ?? ''] ?? null;
            $offers = $history[$proposal->id];
            $current = $offers[0];
            $available = $profile && in_array($proposal->tutor_id, $matches, true)
                && ! array_diff($current['terms']['support'], $profile['accommodation']);
            $item = ['messageContext' => $actions[$proposal->id] ?? null, 'id' => $proposal->id, 'version' => $proposal->version, 'status' => $proposal->status, 'profile' => $profile,
                'available' => $available, 'current' => $current, 'history' => $offers, 'stale' => $current['revision'] !== $r->revision];
            if ($customer) {
                $item['shortlisted'] = $proposal->shortlisted;
            }
            $items[] = $item;
        }

        return ['items' => $items, 'page' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()];
    }

    /** Batch the exact historical roster size for each offer. Repricing an old
     * proposal with the current learner count would change what each party saw.
     *
     * @param array<int,int> $ids
     * @return array<int,list<array<string,mixed>>> */
    private function history(array $ids): array
    {
        $offers = DB::table('proposal_offers as o')->join('request_revisions as v',
            fn ($j) => $j->on('v.request_id', 'o.request_id')->on('v.revision', 'o.request_version'))
            ->select('o.*', 'v.learner_count')->whereIn('proposal_id', $ids)->orderByDesc('o.version')->get();
        $rows = [];
        foreach ($offers as $offer) {
            $terms = OfferTerms::decode($offer);
            $rows[$offer->proposal_id][] = ['terms' => $terms, 'version' => $offer->version, 'side' => $offer->side,
                'revision' => $offer->request_version, 'date' => Date::parse($offer->created_at)->toISOString(), 'count' => $offer->learner_count,
                'total' => OfferTerms::total($terms, $offer->learner_count)];
        }

        return $rows;
    }
}
