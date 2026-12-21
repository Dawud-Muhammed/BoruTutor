<?php

declare(strict_types=1);

namespace App\Services\Agreements;

use App\Models\TutoringRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Called inside the original relationship or eligibility change, with no private reason in the alert. */
final readonly class AgreementAccessChanges
{
    public function __construct(private AgreementEvents $events) {}

    public function notify(User $actor, string $source, int $id): void
    {
        $affected = TutoringRequest::query()->join('tutor_hires as h', 'h.request_id', 'tutoring_requests.id')
            ->join('request_revisions as v', fn ($join) => $join->on('v.request_id', 'h.request_id')->on('v.revision', 'h.request_version'))
            ->select('tutoring_requests.*', 'h.tutor_id')
            ->selectSub(DB::table('agreement_revisions as a')->whereColumn('a.request_id', 'h.request_id')->selectRaw('max(a.revision)'), 'last_revision');
        match ($source) {
            'tutor' => $affected->where('h.tutor_id', $id),
            'group' => $affected->where('v.study_group_id', $id),
            'family' => $affected->where('v.family_roster_id', $id),
            'link' => $affected->whereExists(DB::table('request_requirements')->whereColumn('revision_id', 'v.id')->where('guardian_link_id', $id)),
            'basic' => $affected->whereNotNull('v.study_group_id')->whereExists(DB::table('request_requirements')->whereColumn('revision_id', 'v.id')->where('user_id', $id)),
            default => throw new \LogicException('Unknown eligibility source.'),
        };
        foreach ($affected->get() as $request) {
            $revision = $request->getAttribute('last_revision');
            if ($revision !== null) {
                $this->events->record($request, $actor, 'access', [$request->customer_id, $request->getAttribute('tutor_id')], $revision);
            }
        }
    }
}
