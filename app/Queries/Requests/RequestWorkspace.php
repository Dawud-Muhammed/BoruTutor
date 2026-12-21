<?php

declare(strict_types=1);

namespace App\Queries\Requests;

use App\Models\User;
use App\Queries\Access\Pages;
use App\Queries\TutorEligibility;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class RequestWorkspace
{
    public function __construct(private RequestAuthority $authority, private TutorEligibility $eligibility) {}

    /** @return array<string,mixed> */
    public function read(User $member, ?string $invite = null): array
    {
        $target = null;
        if ($invite) {
            $tutor = $this->eligibility->discoverable()->where('public_id', $invite)->where('user_id', '<>', $member->id)->firstOrFail();
            $target = ['id' => $tutor->public_id, 'name' => $tutor->display_name];
        }
        $mine = $this->authority->current()->where(function (Builder $query) use ($member) {
            $query->where(fn (Builder $q) => $q->whereNull('r.published_at')->where('r.creator_id', $member->id))
                ->orWhere(fn (Builder $q) => $q->whereNotNull('r.published_at')->where('r.customer_id', $member->id));
        });
        if ($invite) {
            $mine->where('r.status', 'open')->whereNull('r.target_id');
        }
        $summary = (clone $mine)->selectRaw('r.status,count(*) AS count')->groupBy('r.status')->pluck('count', 'status');
        $proposals = DB::table('tutor_proposals as p')->whereColumn('p.request_id', 'r.id')->where('p.status', 'active');
        $rows = $mine->select('r.public_id', 'r.status', 'v.title', 'v.kind', 'r.target_id', 'v.revision')
            ->selectSub((clone $proposals)->selectRaw('count(*)'), 'proposals')
            ->selectSub((clone $proposals)->where('p.shortlisted', true)->selectRaw('count(*)'), 'shortlist')
            ->selectSub(DB::table('tutor_invitations as i')->whereColumn('i.request_id', 'r.id')->where('i.status', 'pending')->selectRaw('count(*)'), 'invites')
            ->orderByDesc('r.updated_at')->orderByDesc('r.id')->paginate(12);

        return ['target' => $target, 'summary' => (object) $summary->all(), 'verified' => $this->eligibility->professional($member),
            'requests' => Pages::present($rows, static fn ($row) => [
                'id' => $row->public_id, 'title' => $row->title, 'kind' => $row->kind, 'status' => $row->status, 'revision' => $row->revision,
                'private' => $row->target_id !== null, 'proposals' => $row->proposals, 'invites' => $row->invites, 'shortlist' => $row->shortlist,
            ]), 'incoming' => $invite ? null : $this->incoming($member)];
    }

    /** @return array<string,mixed> */
    private function incoming(User $member): array
    {
        // The tutor sees only their latest invitation and their own proposal state.
        $invitation = DB::table('tutor_invitations as i')->whereColumn('i.request_id', 'r.id')
            ->where('i.tutor_id', $member->id)->orderByDesc('i.id')->limit(1);
        $rows = $this->authority->current()->whereNotNull('r.published_at')
            ->leftJoin('tutor_proposals as p', fn ($join) => $join->on('p.request_id', 'r.id')->where('p.tutor_id', $member->id))
            ->leftJoin('proposal_offers as o', fn ($join) => $join->on('o.proposal_id', 'p.id')->on('o.version', 'p.version'))
            ->where(fn (Builder $q) => $q->whereNotNull('p.id')->orWhereExists(clone $invitation))
            ->select('r.public_id', 'r.status', 'v.title', 'v.kind', 'v.revision', 'p.status as proposal', 'p.version', 'o.side', 'o.request_version')
            ->selectSub((clone $invitation)->select('i.status'), 'invitation')
            ->orderByDesc('r.updated_at')->orderByDesc('r.id')->paginate(12, ['*'], 'inbox');

        return Pages::present($rows, static fn ($row) => [
            'id' => $row->public_id, 'title' => $row->title, 'kind' => $row->kind,
            'status' => $row->status === 'hired' && $row->proposal !== 'selected' ? 'closed' : $row->status, 'proposal' => $row->proposal,
            'revision' => $row->version, 'invitation' => $row->invitation, 'counter' => $row->side === 'customer' && $row->proposal === 'active',
            'stale' => $row->proposal === 'active' && $row->request_version !== $row->revision,
        ]);
    }
}
