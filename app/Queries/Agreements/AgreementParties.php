<?php

declare(strict_types=1);

namespace App\Queries\Agreements;

use App\Data\AgreementState;
use App\Services\Offers\OfferTerms;
use App\Services\Participation\SealedRoster;
use App\Services\Requests\RequestAvailability;
use Illuminate\Support\Facades\DB;

final readonly class AgreementParties
{
    public function __construct(private SealedRoster $rosters) {}

    /** @return array<string,string> */
    public function names(AgreementState $state): array
    {
        $r = $state->request;
        $names = DB::table('users')->whereIn('id', [$r->customer_id, $r->payer_id])->pluck('name', 'id');
        $tutor = DB::table('member_profiles')->where('user_id', $state->offer->tutor_id)->value('display_name');

        return ['customer' => $names[$r->customer_id], 'payer' => $names[$r->payer_id], 'approver' => $names[$r->customer_id], 'tutor' => $tutor];
    }

    public function participation(AgreementState $state): ?int
    {
        $v = $state->requirements;
        // For one learner the immutable request revision itself is the individual
        // roster (including its guardian link). Never manufacture a family plan.
        if ($state->latest || ! $v->source_version) {
            return $state->latest?->participation_id;
        }
        $people = [];
        foreach (DB::table('request_requirements')->where('revision_id', $v->id)->get() as $row) {
            $people[$row->user_id] ??= ['grade' => $row->grade, 'link' => $row->guardian_link_id, 'subjects' => []];
            $people[$row->user_id]['subjects'][] = $row->subject;
        }
        abort_unless(count($people) === $v->learner_count, 409);

        return $this->rosters->seal($people, [
            'kind' => $v->kind, 'version' => $v->source_version, 'study_group_id' => $v->study_group_id, 'family_roster_id' => $v->family_roster_id,
            'customer_id' => $state->request->customer_id, 'payer_id' => $state->request->payer_id, 'tutor_id' => $state->offer->tutor_id,
            'language' => $v->language, 'format' => $v->format,
        ])->id;
    }

    /** @return array<string,mixed> */
    public function source(AgreementState $state): array
    {
        $v = $state->requirements;
        $offer = $state->offer;
        $terms = OfferTerms::decode($offer);
        $learners = [];
        foreach (DB::table('request_requirements')->where('revision_id', $v->id)->orderBy('user_id')->orderBy('subject')->get() as $row) {
            $learners[$row->user_id] ??= ['number' => count($learners) + 1, 'pairs' => []];
            $learners[$row->user_id]['pairs'][] = ['grade' => $row->grade, 'subject' => $row->subject];
        }

        return $this->names($state) + [
            'title' => $v->title, 'kind' => $v->kind, 'requestVersion' => $v->revision, 'proposal' => $offer->proposal_id, 'offerVersion' => $offer->version,
            'learners' => array_values($learners), 'language' => $v->language, 'format' => $v->format, 'method' => $v->method, 'area' => $v->area,
            'timezone' => $v->timezone, 'direct' => $state->request->target_id !== null, 'start' => $v->start_date, 'rosterVersion' => $v->source_version,
            'days' => json_decode($v->days, true, flags: JSON_THROW_ON_ERROR), 'time' => sprintf('%02d:%02d', intdiv($v->starts, 60), $v->starts % 60),
            'availability' => RequestAvailability::summary($v),
        ] + array_intersect_key($terms, array_flip(['schedule', 'unit', 'amount', 'per_person', 'sessions', 'minutes', 'frequency']));
    }
}
