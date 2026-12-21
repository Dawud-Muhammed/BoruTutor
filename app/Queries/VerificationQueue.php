<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\ReviewPermission;
use App\Models\MemberProfile;
use App\Models\ProfileSubmission;
use App\Models\User;
use App\Policies\VerificationPolicy;
use App\Queries\Access\Pages;
use App\Services\Access\AccessAudit;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

final readonly class VerificationQueue
{
    public function __construct(private VerificationPolicy $policy, private TutorEligibility $eligibility, private AccessAudit $audit) {}

    /** @return array<string,mixed> */
    public function summary(User $actor): array
    {
        $profile = MemberProfile::find($actor->id);
        $summary = ['exists' => $profile !== null, 'basic' => 'draft', 'tutor' => 'draft', 'eligible' => false, 'published' => false];
        if (! $profile) {
            return $summary;
        }
        foreach (['basic', 'tutor'] as $kind) {
            $summary[$kind] = ProfileSubmission::whereHas('record', fn ($r) => $r->where('subject_id', $actor->id))
                ->where('kind', $kind)->latest('id')->value('status') ?? 'draft';
        }
        $summary['eligible'] = $summary['tutor'] === 'approved' && $this->eligibility->professional($actor);
        $summary['published'] = $summary['eligible'] && $profile->published;

        return $summary;
    }

    public function pending(User $actor): ?int
    {
        return $this->policy->viewAny($actor) ? $this->policy->scoped($actor)->where('status', 'pending')->count() : null;
    }

    /** @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function listing(User $actor, array $filters): array
    {
        $pending = $this->pending($actor);
        abort_if($pending === null, 403);
        $query = $this->policy->scoped($actor);
        foreach (['kind', 'status'] as $name) {
            if (filled($filters[$name] ?? null)) {
                $query->where($name, $filters[$name]);
            }
        }
        if (filled($filters['q'] ?? null)) {
            $query->where('display_name', 'ilike', Pages::search($filters['q']));
        }
        $page = $query->select(['id', 'display_name', 'kind', 'status', 'revision', 'submitted_at'])
            ->orderByRaw("(status='pending') DESC")->latest('id')->paginate(12);

        return ['records' => ['data' => array_map(static fn ($item) => $item->toArray() + ['decisions' => []], $page->items()),
            'total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
            'pending' => $pending, 'filters' => ['kind' => $filters['kind'] ?? '', 'status' => $filters['status'] ?? '', 'q' => $filters['q'] ?? '']];
    }

    /** @return array<string,mixed> */
    public function detail(User $actor, int $id): array
    {
        $item = $this->policy->scoped($actor)->find($id);
        if (! $item) {
            $this->audit->record($actor, 'verification.denied', 'record', $id, outcome: 'denied');
            abort(404);
        }
        $docs = $item->kind === 'tutor' && in_array($item->status, ['pending', 'approved'], true)
            && $this->policy->allows($actor, $item, ReviewPermission::Evidence);
        $snapshot = $item->snapshot;
        if ($item->kind === 'tutor') {
            foreach ($snapshot['qualifications'] as &$qualification) {
                unset($qualification['id']);
                if (! $docs) {
                    unset($qualification['evidence_uuid']);
                }
            }
            unset($qualification);
        }
        $history = $this->history($actor, $item->kind, $item->record_id, $id);

        return ['submission' => collect($history)->firstWhere('id', $id), 'snapshot' => $snapshot,
            'history' => $history, 'canViewEvidence' => $docs,
            'canDecide' => $item->status === 'pending' && $this->policy->decide($actor, $item),
            'canRevoke' => $item->status === 'approved' && $this->policy->decide($actor, $item, true)];
    }

    /** @return list<array<string,mixed>> */
    public function history(User $actor, string $kind, ?int $record = null, ?int $through = null): array
    {
        $query = $record === null
            ? ProfileSubmission::whereHas('record', fn ($r) => $r->where('subject_id', $actor->id))
            : $this->policy->scoped($actor)->where('record_id', $record)->where('id', '<=', $through);
        $items = $query->where('kind', $kind)->latest('id')->limit(20)
            ->get(['id', 'revision', 'display_name', 'submitted_at', 'kind', 'status']);
        $groups = DB::table('profile_decisions')->whereIn('submission_id', $items->modelKeys())->orderBy('id')->get()
            ->groupBy('submission_id');
        $result = [];
        foreach ($items as $item) {
            $decisions = [];
            foreach ($groups->get($item->id, []) as $row) {
                $decisions[] = ['decision' => $row->decision, 'feedback' => $row->feedback ? Crypt::decryptString($row->feedback) : null,
                    'decided_at' => Date::parse($row->decided_at)->toISOString()]
                    + ($record !== null ? ['notes' => $row->notes ? Crypt::decryptString($row->notes) : null] : []);
            }
            $result[] = $item->toArray() + ['decisions' => $decisions];
        }

        return $result;
    }
}
