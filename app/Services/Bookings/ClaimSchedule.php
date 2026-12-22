<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use stdClass;

final class ClaimSchedule
{
    /** @param list<int> $participants Tutor first, then each learner in the sealed roster. */
    public static function insert(stdClass $session, int $attemptId, array $participants): void
    {
        // A separate insert per participant makes a late exclusion violation roll back
        // earlier successful inserts too. The surrounding transaction owns the full scope.
        foreach ($participants as $participant) {
            try {
                DB::insert("INSERT INTO participant_claims(booking_id,session_id,attempt_id,participant_id,occupied_range)
                    VALUES (?,?,?,?,tstzrange(?::timestamptz,?::timestamptz,'[)'))",
                    [$session->booking_id, $session->id, $attemptId, $participant, $session->starts_at, $session->ends_at]);
            } catch (QueryException $failure) {
                if ($failure->getCode() !== '23P01') {
                    throw $failure;
                }
                throw new DomainException('bkConflict');
            }
        }
    }
}
