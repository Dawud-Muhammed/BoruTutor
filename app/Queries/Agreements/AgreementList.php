<?php

declare(strict_types=1);

namespace App\Queries\Agreements;

use App\Models\User;
use App\Policies\ProposalPolicy;
use App\Queries\Requests\RequestAuthority;
use App\Queries\TutorEligibility;
use Illuminate\Database\Query\Builder;

final readonly class AgreementList
{
    public function __construct(private ProposalPolicy $members, private RequestAuthority $authority, private TutorEligibility $eligibility) {}

    /** Same authorized selection for the dashboard counts and paginated agreement list. */
    public function rows(User $actor): Builder
    {
        $this->members->member($actor);

        return $this->authority->current()
            ->join('tutor_hires as h', 'h.request_id', 'r.id')
            ->where('r.status', 'hired')->whereColumn('h.request_version', 'r.revision')
            ->whereColumn('h.customer_id', 'r.customer_id')
            ->where(fn (Builder $q) => $q->where('h.customer_id', $actor->id)->orWhere('h.tutor_id', $actor->id))
            ->whereIn('h.tutor_id', $this->eligibility->discoverable()->select('member_profiles.user_id'))
            ->leftJoin('agreement_revisions as a', fn ($j) => $j->on('a.request_id', 'h.request_id')
                ->whereRaw('a.revision = (SELECT max(revision) FROM agreement_revisions WHERE request_id=h.request_id)'))
            ->leftJoin('agreement_drafts as d', fn ($j) => $j->on('d.request_id', 'r.id')->where('d.author_id', $actor->id))
            ->leftJoin('agreement_acceptances as s', fn ($j) => $j->on('s.request_id', 'a.request_id')->on('s.revision', 'a.revision')
                ->whereRaw("s.side=CASE WHEN h.customer_id=? THEN 'customer' ELSE 'tutor' END", [$actor->id]))
            ->leftJoin('agreement_responses as b', fn ($j) => $j->on('b.request_id', 'a.request_id')->on('b.revision', 'a.revision'))
            ->selectRaw("r.public_id,v.title,v.kind,COALESCE(a.revision,0) AS revision,a.total,
                CASE WHEN h.customer_id=? THEN 'customer' ELSE 'tutor' END AS side,
                CASE
                    WHEN EXISTS (SELECT FROM agreement_finalizations WHERE request_id=r.id AND revision=a.revision) THEN 'accepted'
                    WHEN b.decision IS NOT NULL THEN b.decision
                    WHEN d.revision=COALESCE(a.revision,0) THEN 'draft'
                    WHEN a.revision IS NULL THEN 'prepare'
                    WHEN s.side IS NOT NULL THEN 'waiting'
                    WHEN EXISTS (SELECT FROM agreement_acceptances WHERE request_id=r.id AND revision=a.revision) THEN 'review'
                    ELSE 'awaiting'
                END AS status", [$actor->id]);
    }

    /** @return array<string,mixed> */
    public function page(User $actor, int $page): array
    {
        $records = $this->rows($actor)->orderByDesc('h.created_at')->orderByDesc('h.request_id')->paginate(12, ['*'], 'page', $page);
        $items = [];
        foreach ($records as $row) {
            $items[] = ['publicId' => $row->public_id, 'title' => $row->title, 'kind' => $row->kind, 'revision' => $row->revision,
                'total' => $row->total, 'side' => $row->side, 'status' => $row->status];
        }

        return ['items' => $items, 'page' => $page, 'last' => $records->lastPage()];
    }
}
