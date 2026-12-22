<?php

declare(strict_types=1);

namespace App\Actions\Agreements;

use App\Data\AgreementPrice;
use App\Data\AgreementState;
use App\Data\LessonPattern;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Queries\Agreements\AgreementParties;
use App\Queries\Agreements\CommercialTerms;
use App\Queries\Scheduling\Availability;
use App\Services\Agreements\AgreementBook;
use App\Services\Agreements\AgreementEvents;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final readonly class ProposeAgreement
{
    public function __construct(private AgreementBook $book, private AgreementParties $parties,
        private CommercialTerms $commercial, private AgreementEvents $events) {}

    /** @param array<string,mixed> $input Validated editor fields, never a client-calculated financial snapshot.
     * @return array<string,mixed> */
    public function execute(User $actor, TutoringRequest $request, array $input): array
    {
        return $this->book->open($actor, $request, $input['revision'], function (AgreementState $state) use ($actor, $input) {
            $terms = isset($input['pattern'])
                ? LessonPattern::expand($input, $state->requirements->learner_count, $state->voluntary)
                : array_intersect_key($input, AgreementPrice::rules());
            // Preview the dated rows for a custom split without suggesting a
            // redistribution of a previously accepted agreement. An incomplete
            // allocation cannot be saved, submitted or quoted.
            if ($input['operation'] === 'preview' && LessonPattern::requiresAllocation($terms, $state->voluntary)
                && ! $terms['pattern']['split']) {
                return ['terms' => $terms];
            }
            $quote = $this->commercial->quote($terms, $state->requirements->learner_count, $state->offer->tutor_id, $state->voluntary);
            if ($input['operation'] !== 'draft' && ! AgreementBook::upcoming($terms)) {
                throw new DomainException('comCoverage');
            }
            if ($input['operation'] === 'preview') {
                return ['terms' => $terms, 'quote' => $quote, 'available' => Availability::openPlan($state->offer->tutor_id,
                    $state->requirements->format, $terms['lessons'], $state->request->id)];
            }

            $r = $state->request;
            abort_unless($input['consent'] === ($state->consent->id ?? 0), 409);
            $draft = ['request_id' => $r->id, 'author_id' => $actor->id];
            if ($input['operation'] === 'draft') {
                DB::table('agreement_drafts')->updateOrInsert($draft, [
                    'revision' => $input['revision'], 'terms' => Crypt::encryptString(json_encode($terms, JSON_THROW_ON_ERROR)),
                ]);
                $this->events->record($r, $actor, 'draft', [], $input['revision']);
            } else {
                abort_unless($input['operation'] === 'submit', 422);
                $this->publish($state, $actor, $input, $terms, $quote);
                DB::table('agreement_drafts')->where($draft)->delete();
            }

            return ['saved' => true];
        });
    }

    /** @param array<string,mixed> $input
     * @param array<string,mixed> $terms
     * @param array<string,mixed> $quote */
    private function publish(AgreementState $state, User $actor, array $input, array $terms, array $quote): void
    {
        $this->book->assertUnfunded($state);
        abort_if($quote['missing'] || $input['active'] !== ($state->active->revision ?? 0), 409);
        foreach (['conditions', 'policy', 'destination'] as $key) {
            abort_unless($input[$key] === ($quote[$key]['version'] ?? 0), 409);
        }

        $r = $state->request;
        $revision = $input['revision'] + 1;
        DB::table('agreement_revisions')->insert([
            'request_id' => $r->id, 'revision' => $revision, 'edition' => ($state->active->edition ?? 0) + 1,
            'replaces' => $state->active?->revision, 'customer_id' => $r->customer_id, 'tutor_id' => $state->offer->tutor_id,
            'participation_id' => $this->parties->participation($state), 'author_id' => $actor->id,
            'names' => Crypt::encryptString(json_encode($this->parties->names($state), JSON_THROW_ON_ERROR)),
            'consent_id' => $state->consent?->id,
            'terms' => json_encode($terms, JSON_THROW_ON_ERROR), 'quote' => json_encode($quote, JSON_THROW_ON_ERROR),
        ]);
        $event = match (true) {
            $revision === 1 => 'submitted',
            $state->active?->revision === $input['revision'] => 'replacement',
            default => 'counter',
        };
        $this->events->record($r, $actor, $event, [$state->other()], $revision);
    }
}
