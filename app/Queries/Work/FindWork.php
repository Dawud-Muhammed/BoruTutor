<?php

declare(strict_types=1);

namespace App\Queries\Work;

use App\Models\User;
use App\Queries\Discovery\SubjectTerms;
use App\Queries\Requests\RequestAuthority;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class FindWork
{
    public function __construct(private RequestAuthority $authority) {}

    public function visible(): Builder
    {
        return $this->authority->current()->whereNull('r.target_id')->where('r.status', 'open');
    }

    /** @return list<array<string,mixed>> */
    public function latest(?User $viewer): array
    {
        // Scan the publication index in order and stop at the third eligible request.
        // A scalar check keeps PostgreSQL from reordering the whole authority join
        // ahead of LIMIT. A revoked entry is skipped and the next one is checked.
        $eligible = $this->visible()->select('r.id')->whereColumn('r.id', 'candidate.id');
        $newest = DB::table('tutoring_requests as candidate')
            ->whereNull('candidate.target_id')->where('candidate.status', 'open')
            ->where('candidate.id', '=', $eligible)
            ->orderByDesc('candidate.published_at')->orderByDesc('candidate.id')->limit(3)
            ->select('candidate.id', 'candidate.revision');

        return $this->cards($this->loadPage($newest)->orderByDesc('r.published_at')->orderByDesc('r.id'), $viewer);
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return array{items:list<array<string,mixed>>,total:int,page:int,last:int}
     */
    public function search(array $filters = [], ?User $viewer = null, int $perPage = 6): array
    {
        $query = $this->visible();
        $this->requirements($query, $filters);
        $this->preferences($query, $filters);
        $order = ($filters['sort'] ?? '') === 'oldest' ? 'asc' : 'desc';
        $page = max(1, min(10000, (int) ($filters['page'] ?? 1)));
        $perPage = max(1, min(6, $perPage));
        $offset = ($page - 1) * $perPage;

        // Count and page the same authorised snapshot. Defer proposal counts,
        // bookmarks and public subject summaries until after choosing the six IDs.
        $ranked = $query->select('r.id', 'r.revision')
            ->selectRaw("row_number() OVER (ORDER BY r.published_at $order, r.id $order) AS position, count(*) OVER () AS matches");
        $slice = DB::query()->fromSub($ranked, 'ranked')
            ->whereRaw('CASE WHEN matches > ? THEN position BETWEEN ? AND ? ELSE position <= ? END',
                [$offset, $offset + 1, $offset + $perPage, $perPage])
            ->orderBy('position')->limit($perPage);
        $rows = $this->project($this->loadPage($slice), $viewer)->addSelect('page.matches')->orderBy('page.position')->get();
        $total = (int) ($rows->first()->matches ?? 0);
        $last = max(1, (int) ceil($total / $perPage));
        $items = array_values($rows->map(WorkCard::present(...))->all());

        return ['items' => $items, 'total' => $total, 'page' => $page > $last ? 1 : $page, 'last' => $last];
    }

    private function loadPage(Builder $page): Builder
    {
        return DB::query()->fromSub($page, 'page')
            ->join('tutoring_requests as r', 'r.id', 'page.id')
            ->join('request_revisions as v', fn ($join) => $join->on('v.request_id', 'page.id')->on('v.revision', 'page.revision'));
    }

    /** @param array<string,mixed> $filters */
    private function requirements(Builder $query, array $filters): void
    {
        $text = $filters['q'] ?? '';
        $subjects = SubjectTerms::subjects($text);
        if (! empty($filters['subject'])) {
            if ($subjects && ! in_array($filters['subject'], $subjects, true)) {
                $query->whereRaw('FALSE');

                return;
            }
            $subjects = [$filters['subject']];
        } elseif ($text !== '' && ! $subjects) {
            $query->whereRaw("strpos(lower(concat_ws(' ',v.title,v.brief)),lower(?)) > 0", [$text]);
        }
        if (! $subjects && empty($filters['grade'])) {
            return;
        }
        $pairs = DB::table('request_requirements as rr')->whereColumn('rr.revision_id', 'v.id')
            ->when($subjects, fn (Builder $q) => $q->whereIn('rr.subject', $subjects))
            ->when($filters['grade'] ?? null, fn (Builder $q, $grade) => $q->where('rr.grade', $grade));
        $query->whereExists($pairs);
    }

    /** @param array<string,mixed> $filters */
    private function preferences(Builder $query, array $filters): void
    {
        foreach (['area', 'language'] as $column) {
            if (isset($filters[$column])) {
                $query->where('v.'.$column, $filters[$column]);
            }
        }
        foreach (['unit', 'format'] as $column) {
            if (! empty($filters[$column])) {
                $query->whereIn('v.'.$column, (array) $filters[$column]);
            }
        }
        if (! empty($filters['kind'])) {
            $kinds = (array) $filters['kind'];
            if (in_array('individual', $kinds, true)) {
                array_push($kinds, 'self', 'linked');
            }
            $query->whereIn('v.kind', $kinds);
        }
        $posted = (array) ($filters['posted'] ?? []);
        if (count($posted) === 1) {
            $query->whereIn('v.kind', $posted[0] === 'student' ? ['self', 'group'] : ['linked', 'family']);
        }
    }

    /** @return list<array<string,mixed>> */
    public function cards(Builder $query, ?User $viewer, bool $detail = false): array
    {
        return array_values($this->project($query, $viewer, $detail)->get()->map(WorkCard::present(...))->all());
    }

    private function project(Builder $query, ?User $viewer, bool $detail = false): Builder
    {
        $query->select(WorkCard::FIELDS);
        if ($detail) {
            $query->addSelect(WorkCard::DETAIL);
        }
        $query->selectSub(DB::table('request_requirements as req')
            ->selectRaw("jsonb_agg(DISTINCT jsonb_build_object('subject',subject,'grade',grade))")
            ->whereColumn('req.revision_id', 'v.id'), 'pairs');
        $applications = DB::table('tutor_proposals as proposal')->whereColumn('proposal.request_id', 'r.id');
        $query->selectSub((clone $applications)->selectRaw('COUNT(*)')->where('proposal.status', 'active'), 'proposal_count');
        if ($viewer && ! $viewer->isPrivileged()) {
            $query->selectSub($applications->selectRaw('true')->where('proposal.tutor_id', $viewer->id)->limit(1), 'applied')
                ->selectSub(DB::table('request_bookmarks as b')->selectRaw('true')->whereColumn('b.request_id', 'r.id')
                    ->where('b.user_id', $viewer->id), 'saved')
                ->selectRaw('r.customer_id = ? as customer, r.creator_id = ? as creator', [$viewer->id, $viewer->id]);
        }

        return $query;
    }

    /** @return array<string,mixed>|null */
    public function detail(string $publicId, ?User $viewer = null): ?array
    {
        $query = $this->visible()->where('r.public_id', $publicId);

        return $this->cards($query, $viewer, true)[0] ?? null;
    }
}
