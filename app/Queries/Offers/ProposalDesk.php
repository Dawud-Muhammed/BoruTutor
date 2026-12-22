<?php

declare(strict_types=1);

namespace App\Queries\Offers;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Policies\ProposalPolicy;
use App\Queries\Discovery\TutorOffers;
use App\Queries\Messaging\ConversationContexts;
use App\Queries\Requests\RequestAuthority;
use App\Services\Offers\TutorMatch;
use App\Services\Requests\RequestAvailability;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ProposalDesk
{
    public function __construct(private ProposalPolicy $policy, private TutorMatch $match, private RequestAuthority $authority, private ProposalRows $rows, private ConversationContexts $conversations) {}

    /** Private data is loaded separately, never serialized into navigation history.
     * @param array<string,mixed> $filters
     * @return array<string,mixed> */
    public function read(User $actor, TutoringRequest $request, array $filters = []): array
    {
        return DB::transaction(function () use ($actor, $request, $filters): array {
            $r = TutoringRequest::whereKey($request->id)->sharedLock()->firstOrFail();
            abort_unless($this->policy->view($actor, $r), 404);
            $this->authority->assertCurrent($r, false);
            $customer = $this->policy->customer($actor, $r);
            abort_if(! $customer && array_intersect_key($filters, array_flip(['compare', 'shortlist', 'tutor', 'search'])), 403);
            $v = $this->match->requirements($r);
            if ($r->status !== 'open') {
                unset($filters['compare'], $filters['shortlist']);
            }
            $desk = $this->rows->for($actor, $r, $customer, $filters);
            $invites = $this->invitations($actor, $r, $customer ? null : $actor->id, $filters['invitations'] ?? 1);
            $canOffer = ! $customer && $r->status === 'open' && $this->match->can($r, $actor);
            $canInvite = $customer && $r->status === 'open' && ! $r->target_id;
            $hire = $r->status === 'hired' ? DB::table('tutor_hires as h')
                ->join('proposal_offers as o', 'o.id', 'h.offer_id')->where('h.request_id', $r->id)
                ->when(! $customer, fn ($q) => $q->where('h.tutor_id', $actor->id))->first(['o.version', 'h.tutor_id']) : null;
            $profile = $canOffer ? DB::table('member_profiles')->where('user_id', $actor->id)
                ->select('unit', 'rate_santim')
                ->selectSub(TutorOffers::references()->where('v.group_name', 'accommodation')
                    ->selectRaw('json_agg(tr.code ORDER BY tr.code)'), 'support')->first() : null;
            if ($profile) {
                $profile->support = json_decode($profile->support ?? '[]', true, flags: JSON_THROW_ON_ERROR);
            }

            return $desk + [
                'request' => $this->summary($v, $r, $customer),
                'customer' => $customer, 'direct' => $r->target_id !== null,
                'status' => $r->status === 'hired' && ! $hire ? 'closed' : $r->status,
                'selected' => $hire !== null, 'agreed' => $hire && DB::table('agreement_finalizations')->where('request_id', $r->id)->exists(),
                'winner' => $hire ? ['version' => $hire->version, 'name' => $this->rows->names([$hire->tutor_id])[$hire->tutor_id] ?? null] : null, 'invitations' => $invites, 'canInvite' => $canInvite,
                'canOffer' => $canOffer && (! $r->target_id || DB::table('tutor_invitations')->where('request_id', $r->id)
                    ->where('request_version', $r->revision)->where('tutor_id', $actor->id)->where('status', 'accepted')->exists()),
                'profile' => $profile,
                'eligible' => $canInvite ? $this->eligible($r, $filters) : [],
            ];
        });
    }

    /** Exclude names of learners and private support even on a direct opportunity.
     * @return array<string,mixed> */
    private function summary(stdClass $v, TutoringRequest $r, bool $customer): array
    {
        $summary = array_intersect_key((array) $v, array_flip(['title', 'brief', 'objective', 'revision', 'kind', 'learner_count',
            'format', 'language', 'area', 'method', 'duration', 'frequency', 'sessions', 'unit', 'amount_santim', 'per_person', 'start_date']));
        $summary['support'] = json_decode($v->support, true, flags: JSON_THROW_ON_ERROR);
        $summary['availability'] = RequestAvailability::summary($v);
        $summary['days'] = json_decode($v->days, true, flags: JSON_THROW_ON_ERROR);
        $summary['hours'] = sprintf('%02d:%02d–%02d:%02d', intdiv($v->starts, 60), $v->starts % 60, intdiv($v->ends, 60), $v->ends % 60);
        $summary['pairs'] = DB::table('request_requirements')->where('revision_id', $v->id)->select('subject', 'grade')->distinct()->get()->all();
        if ($customer) {
            $names = User::whereKey([$r->customer_id, $r->payer_id])->pluck('name', 'id');
            $summary['customer'] = $names[$r->customer_id];
            $summary['payer'] = $names[$r->payer_id];
        }

        return $summary;
    }

    /** @param array<string,mixed> $filters
     * @return array<int,array{id:string,name:string}> */
    private function eligible(TutoringRequest $r, array $filters): array
    {
        $finished = DB::table('tutor_proposals')->where('request_id', $r->id)->where('status', '<>', 'active')->select('tutor_id');
        $q = $this->match->eligible($r)->whereNotIn('member_profiles.user_id', $finished)->select('public_id', 'display_name');
        if (isset($filters['tutor'])) {
            $q->where('public_id', $filters['tutor']);
        } elseif (isset($filters['search'])) {
            $q->whereRaw('strpos(lower(display_name),lower(?))>0', [$filters['search']]);
        }

        return $q->limit(25)->get()->map(fn ($row) => ['id' => $row->public_id, 'name' => $row->display_name])->all();
    }

    /** @return array<string,mixed> */
    private function invitations(User $actor, TutoringRequest $request, ?int $tutor, int $page): array
    {
        $records = DB::table('tutor_invitations')->where('request_id', $request->id)
            ->when($tutor, fn ($q) => $q->where('tutor_id', $tutor))->orderByDesc('id')->paginate(10, ['*'], 'invitations', $page);
        $ids = $records->getCollection()->pluck('tutor_id')->all();
        $names = $tutor ? [] : $this->rows->names($ids);
        $actions = $this->conversations->actions($actor, 'invitation', $records->getCollection()->pluck('id')->all());
        $rows = [];
        foreach ($records as $row) {
            $rows[] = ['messageContext' => $actions[$row->id] ?? null, 'id' => $row->id, 'status' => $row->status, 'revision' => $row->request_version,
                'name' => $names[$row->tutor_id] ?? null, 'proposal' => $row->proposal_id,
                'note' => $row->note ? Crypt::decryptString($row->note) : null, 'date' => Date::parse($row->created_at)->toISOString()];
        }

        return ['items' => $rows, 'page' => $page, 'last' => $records->lastPage()];
    }
}
