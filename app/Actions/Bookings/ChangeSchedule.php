<?php

declare(strict_types=1);

namespace App\Actions\Bookings;

use App\Data\AgreementState;
use App\Data\BookingPlan;
use App\Models\User;
use App\Queries\Scheduling\Availability;
use App\Services\Bookings\BookingEvents;
use App\Services\Bookings\BookingLock;
use App\Services\Bookings\ClaimSchedule;
use App\Services\Bookings\ReservationState;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ChangeSchedule
{
    public function __construct(private BookingLock $lock, private BookingEvents $events, private ExpireReservation $expiry) {}

    /** @param array<string,mixed> $input */
    public function execute(User $actor, string $publicId, array $input): void
    {
        $conflict = false;
        $this->lock->update($actor, $publicId, $input['version'], function (AgreementState $state, BookingPlan $plan, stdClass $booking, stdClass $attempt) use ($actor, $input, &$conflict) {
            $conflict = false;
            $operation = $input['operation'];
            if ($operation === 'propose') {
                $session = DB::table('booking_sessions')->where('booking_id', $booking->id)
                    ->where('occurrence', $input['session'])->whereNull('cancelled_at')->lockForUpdate()->firstOrFail();
                $id = $this->propose($actor, $state, $plan, $attempt, $session, $input);
                $event = 'proposed';
            } else {
                $change = DB::table('schedule_changes')->where('booking_id', $booking->id)
                    ->where('public_id', $input['change'])->lockForUpdate()->firstOrFail();
                $id = $change->id;
                abort_unless(($actor->id === $change->proposer_id) === ($operation === 'withdraw'), 403);
                if ($change->status !== 'pending' || $change->attempt_id !== $attempt->id) {
                    throw new DomainException('bkStale');
                }
                $event = match ($operation) {
                    'withdraw' => 'withdrawn',
                    'decline' => 'declined',
                    'accept' => $this->swap($state, $attempt, $change) ? 'accepted' : 'conflict',
                    default => abort(422),
                };
                $conflict = $event === 'conflict';
                DB::table('schedule_changes')->where('id', $id)->update(['status' => $event, 'responder_id' => $actor->id, 'decided_at' => now()]);
            }
            ReservationState::advance($booking, $booking->status);
            $this->events->record($booking, $actor, $event, $booking->status, $id);
        });
        if ($conflict) {
            throw new DomainException('bkConflict');
        }
    }

    /** @param array<string,mixed> $input */
    private function propose(User $actor, AgreementState $state, BookingPlan $plan, stdClass $attempt, stdClass $session, array $input): int
    {
        [$start,$end] = $plan->interval($session->occurrence, $input['date'], $input['time']);
        if (($attempt->status === 'reserved' && $start->lt($attempt->expires_at))
            || now()->gte($session->starts_at) || $start <= now() || $start->eq($session->starts_at)
            || ! Availability::open($state->offer->tutor_id, $state->requirements->format, $start, $end, $session->id, array_slice(BookingPlan::participants($state), 1))) {
            throw new DomainException('bkUnavailable');
        }
        if (DB::table('schedule_changes')->where('session_id', $session->id)->where('status', 'pending')->exists()) {
            throw new DomainException('bkStale');
        }

        return DB::table('schedule_changes')->insertGetId([
            'booking_id' => $session->booking_id, 'session_id' => $session->id, 'session_version' => $session->version,
            'attempt_id' => $attempt->id, 'proposer_id' => $actor->id, 'starts_at' => $session->starts_at, 'ends_at' => $session->ends_at,
            'proposed_start' => $start->toISOString(), 'proposed_end' => $end->toISOString(),
            'reason' => filled($input['reason'] ?? null) ? Crypt::encryptString($input['reason']) : null,
        ]);
    }

    private function swap(AgreementState $state, stdClass $attempt, stdClass $change): bool
    {
        $session = DB::table('booking_sessions')->where('id', $change->session_id)->whereNull('cancelled_at')->lockForUpdate()->firstOrFail();
        if ($session->version !== $change->session_version || now()->gte($session->starts_at) || now()->gte($change->proposed_start)) {
            throw new DomainException('bkStale');
        }
        $participants = BookingPlan::participants($state);
        $this->expiry->due($participants, except: $attempt->id);
        $start = CarbonImmutable::parse($change->proposed_start);
        $end = CarbonImmutable::parse($change->proposed_end);
        if (! Availability::advertised($state->offer->tutor_id, $state->requirements->format, $start, $end)) {
            return false;
        }
        try {
            // Roll back to this savepoint before recording a conflict. Other transactions
            // never see the original interval released unless the entire swap commits.
            DB::transaction(function () use ($session, $change, $attempt, $participants) {
                ReservationState::release($attempt->id, $session->id);
                $session->starts_at = $change->proposed_start;
                $session->ends_at = $change->proposed_end;
                ClaimSchedule::insert($session, $attempt->id, $participants);
                // A competing transaction can keep the exclusion check waiting until lesson time.
                if (now()->gte($change->starts_at) || now()->gte($change->proposed_start)) {
                    throw new DomainException('bkStale');
                }
                if ($attempt->status === 'reserved' && now()->gte($attempt->expires_at)) {
                    throw new DomainException('bkExpired');
                }
                DB::table('booking_sessions')->where('id', $session->id)->update([
                    'version' => $session->version + 1, 'starts_at' => $session->starts_at, 'ends_at' => $session->ends_at,
                ]);
            });
        } catch (DomainException $failure) {
            if ($failure->getMessage() !== 'bkConflict') {
                throw $failure;
            }

            return false;
        }

        return true;
    }
}
