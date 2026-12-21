<?php

declare(strict_types=1);

namespace App\Actions\Agreements;

use App\Data\AgreementState;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Queries\Agreements\CommercialTerms;
use App\Services\Agreements\AgreementBook;
use App\Services\Agreements\AgreementEvents;
use DomainException;
use Illuminate\Support\Facades\DB;

final readonly class AcceptAgreementRevision
{
    public function __construct(private AgreementBook $book, private CommercialTerms $commercial, private AgreementEvents $events) {}

    public function execute(User $actor, TutoringRequest $request, int $revision): void
    {
        $this->book->open($actor, $request, $revision, function (AgreementState $state) use ($actor, $revision) {
            if ($state->active?->revision === $revision) {
                return;
            }
            $this->book->assertPending($state);
            $this->book->assertUnfunded($state);
            $current = $state->latest;
            abort_unless($current && $current->consent_id === $state->consent?->id && $current->replaces === $state->active?->revision, 409);

            $r = $state->request;
            $key = ['request_id' => $r->id, 'revision' => $revision];
            $terms = json_decode($current->terms, true, flags: JSON_THROW_ON_ERROR);
            abort_unless(AgreementBook::upcoming($terms), 409);
            try {
                $expected = $this->commercial->quote($terms, $state->requirements->learner_count, $state->offer->tutor_id, $state->voluntary);
            } catch (DomainException) {
                abort(409);
            }
            // JSONB compares every typed value and ordered lesson, ignoring object key order.
            abort_if($expected['missing'] || ! DB::table('agreement_revisions')->where($key)
                ->whereRaw('quote = ?::jsonb', [json_encode($expected, JSON_THROW_ON_ERROR)])->exists(), 409);

            $accepted = DB::table('agreement_acceptances')->where($key)->pluck('side');
            if ($accepted->containsStrict($state->side)) {
                return;
            }
            DB::table('agreement_acceptances')->insert($key + ['side' => $state->side]);
            if ($accepted->isEmpty()) {
                $this->events->record($r, $actor, 'accepted', [$state->other()], $revision);

                return;
            }
            // The foreign keys bind both sides to this exact sealed snapshot.
            DB::table('agreement_finalizations')->insert($key + ['edition' => $current->edition]);
            $this->events->record($r, $actor, 'finalized', [$r->customer_id, $current->tutor_id], $revision);
        });
    }
}
