<?php

declare(strict_types=1);

namespace App\Queries\Agreements;

use App\Data\AgreementState;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Services\Agreements\AgreementBook;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

final readonly class AgreementDesk
{
    public function __construct(private AgreementBook $book, private AgreementParties $parties, private CommercialTerms $commercial) {}

    /** @return array<string,mixed> */
    public function read(User $actor, TutoringRequest $request): array
    {
        return $this->book->open($actor, $request, null, function (AgreementState $state) use ($actor) {
            $current = $this->commercial->current($state->offer->tutor_id, $state->voluntary);
            $revision = $state->latest->revision ?? 0;
            $draft = DB::table('agreement_drafts')->where('request_id', $state->request->id)
                ->where('author_id', $actor->id)->where('revision', $revision)->value('terms');
            $consent = $state->consent ? ['id' => $state->consent->id, 'arrangements' => self::decrypt($state->consent->arrangements)] : null;

            return [
                'side' => $state->side, 'revision' => $revision, 'active' => $state->active->revision ?? 0,
                'source' => $this->parties->source($state), 'consent' => $consent, 'consentVersion' => $state->consentVersion,
                'voluntary' => $state->voluntary,
                'commercial' => $current, 'draft' => $draft ? self::decrypt($draft) : null,
                'history' => $this->history($state, $current, $consent),
            ];
        });
    }

    /** @param array<string,mixed> $current
     * @param array<string,mixed>|null $consent
     * @return list<array<string,mixed>> */
    private function history(AgreementState $state, array $current, ?array $consent): array
    {
        $rows = DB::table('agreement_revisions as a')->where('a.request_id', $state->request->id)
            ->leftJoin('agreement_responses as b', fn ($j) => $j->on('b.request_id', 'a.request_id')->on('b.revision', 'a.revision'))
            ->leftJoin('agreement_acceptances as c', fn ($j) => $j->on('c.request_id', 'a.request_id')->on('c.revision', 'a.revision')->where('c.side', 'customer'))
            ->leftJoin('agreement_acceptances as t', fn ($j) => $j->on('t.request_id', 'a.request_id')->on('t.revision', 'a.revision')->where('t.side', 'tutor'))
            ->orderByDesc('a.revision')->get(['a.*', 'b.decision', 'c.accepted_at as customer_at', 't.accepted_at as tutor_at']);
        $history = [];
        foreach ($rows as $row) {
            $terms = json_decode($row->terms, true, flags: JSON_THROW_ON_ERROR);
            $status = match (true) {
                $row->revision === $state->active?->revision => 'accepted',
                $row->customer_at && $row->tutor_at => 'replaced',
                $row->decision !== null => $row->decision,
                $row->revision !== $state->latest?->revision => 'superseded',
                default => 'awaiting',
            };
            $sameConsent = $row->consent_id === $state->consent?->id;
            $review = ! $sameConsent || $row->destination !== ($current['destination']['version'] ?? null)
                || ($status === 'awaiting' && ($row->policy !== ($current['policy']['version'] ?? null)
                    || $row->conditions !== ($current['conditions']['version'] ?? null) || ! AgreementBook::upcoming($terms)));
            $history[] = self::decrypt($row->names) + [
                'revision' => $row->revision, 'edition' => $row->edition, 'replaces' => $row->replaces,
                'author' => $row->author_id === $row->customer_id ? 'customer' : 'tutor', 'status' => $status,
                'created' => Date::parse($row->created_at)->toISOString(),
                'customerAt' => $row->customer_at ? Date::parse($row->customer_at)->toISOString() : null,
                'tutorAt' => $row->tutor_at ? Date::parse($row->tutor_at)->toISOString() : null,
                'review' => $review, 'terms' => $terms, 'quote' => json_decode($row->quote, true, flags: JSON_THROW_ON_ERROR),
                // No query fetches a withdrawn grant's protected arrangements.
                'consent' => $sameConsent ? $consent : ($row->consent_id ? ['id' => $row->consent_id, 'arrangements' => null] : null),
            ];
        }

        return $history;
    }

    /** @return array<string,mixed> */
    private static function decrypt(string $encoded): array
    {
        return json_decode(Crypt::decryptString($encoded), true, flags: JSON_THROW_ON_ERROR);
    }
}
