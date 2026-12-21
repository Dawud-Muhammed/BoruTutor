<?php

declare(strict_types=1);

namespace App\Queries\Requests;

use App\Actions\Discovery\SearchTutors;
use App\Data\Hundredths;
use App\Data\ServiceAreas;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Policies\TutoringRequestPolicy;
use App\Queries\ProfileData;
use App\Queries\TutorEligibility;
use App\Services\Requests\RequestRevision;
use Illuminate\Support\Facades\DB;

final readonly class RequestEditor
{
    public function __construct(private ProfileData $profiles, private TutorEligibility $eligibility,
        private RequestAuthority $authority, private RequestRosters $rosters, private RequestRevision $revisions,
        private TutoringRequestPolicy $policy, private SearchTutors $search) {}

    /** @return array<string,mixed> */
    public function create(User $member, ?string $tutorId): array
    {
        $target = null;
        $defaults = null;
        if ($tutorId) {
            $tutor = $this->eligibility->discoverable()->where('public_id', $tutorId)->where('user_id', '<>', $member->id)->firstOrFail();
            $target = ['id' => $tutor->public_id, 'name' => $tutor->display_name];
            // Start from a real advertised pairing and delivery format. A submitted
            // direct invitation still needs the full live eligibility check.
            $card = $this->search->execute([], only: [$tutorId])['tutors'][0] ?? null;
            abort_unless($card !== null, 404);
            $format = in_array('formatOnline', $card['format'], true) ? 'formatOnline' : 'formatInPerson';
            $defaults = $card['pairs'][0] + [
                'language' => $card['teaching_language'][0], 'method' => $card['method'][0],
                'format' => $format, 'area' => $format === 'formatInPerson' ? ($card['place'] ?? 'areaBahirDar') : null,
            ];
        }

        return $this->choices() + ['target' => $target, 'defaults' => $defaults, 'options' => $this->rosters->options($member), 'record' => null, 'history' => []];
    }

    /** @return array<string,mixed> */
    public function read(User $member, string $publicId): array
    {
        $r = TutoringRequest::where('public_id', $publicId)->firstOrFail();
        abort_unless($this->policy->manage($member, $r), 404);
        abort_unless($this->authority->current()->where('r.id', $r->id)->exists(), 404);
        $revision = $this->revisions->latest($r);
        $target = $r->target_id ? $this->eligibility->discoverable()->whereKey($r->target_id)->first() : null;
        $ended = $r->target_id && $r->status === 'open' ? DB::table('tutor_proposals')
            ->where('request_id', $r->id)->where('tutor_id', $r->target_id)
            ->whereIn('status', ['withdrawn', 'declined'])->value('status') : null;
        $data = $this->revisions->input($revision, $target?->public_id, $member->id);
        unset($data['operation_id']);
        $history = DB::table('request_revisions')->where('request_id', $r->id)->where('revision', '<', $r->revision)
            // On handover, the guardian's last draft became the published
            // revision. Earlier drafts remain visible only to their author.
            ->when($member->id !== $r->creator_id, fn ($query) => $query->where('revision', '>=',
                DB::table('request_revisions')->where('request_id', $r->id)->where('author_id', $r->creator_id)->selectRaw('MAX(revision)')))
            ->orderByDesc('revision')->get(['revision', 'amount_santim', 'unit', 'format', 'title', 'duration', 'frequency', 'sessions', 'start_date'])
            ->map(static fn ($row) => [
                'revision' => $row->revision, 'amount' => Hundredths::format($row->amount_santim), 'unit' => $row->unit, 'format' => $row->format, 'title' => $row->title,
                'duration' => $row->duration, 'frequency' => $row->frequency, 'sessions' => $row->sessions, 'startDate' => $row->start_date,
            ])->all();

        $roles = DB::table('users')->whereIn('id', [$r->payer_id, $r->customer_id, $r->creator_id])->pluck('name', 'id');
        $requirements = DB::table('request_requirements as rr')->where('rr.revision_id', $revision->id);
        $pairs = $revision->kind === 'group'
            ? $requirements->join('member_profiles as m', 'm.user_id', 'rr.user_id')->get(['m.display_name as name', 'rr.grade', 'rr.subject'])
            : $requirements->join('users as u', 'u.id', 'rr.user_id')->get(['u.name', 'rr.grade', 'rr.subject']);
        $options = [['kind' => $revision->kind, 'id' => $data['source'], 'version' => $revision->source_version, 'count' => $revision->learner_count,
            'creator' => $roles[$r->creator_id], 'customer' => $roles[$r->customer_id], 'payer' => $roles[$r->payer_id], 'pairs' => $pairs, 'name' => implode(', ', $pairs->pluck('name')->unique()->all())]];

        return $this->choices() + ['target' => $target ? ['id' => $target->public_id, 'name' => $target->display_name] : null,
            'options' => $options, 'history' => $history, 'record' => [
                'id' => $r->public_id, 'version' => $r->version, 'status' => $r->status, 'revision' => $r->revision, 'private' => $r->target_id !== null,
                'endedProposal' => $ended, 'canEdit' => $ended === null && $this->policy->edit($member, $r)
                    && (! $r->target_id || $target !== null), 'data' => $data,
            ]];
    }

    /** @return array<string,mixed> */
    private function choices(): array
    {
        return ['choices' => $this->profiles->options(), 'places' => array_keys(ServiceAreas::POINTS)];
    }
}
