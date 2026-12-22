<?php

declare(strict_types=1);

namespace App\Actions\Bookings;

use App\Data\AgreementState;
use App\Data\BookingPlan;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Policies\BookingPolicy;
use App\Queries\Scheduling\Availability;
use App\Services\Access\AccessAudit;
use App\Services\Agreements\AgreementBook;
use App\Services\Bookings\BookingEvents;
use App\Services\Bookings\ClaimSchedule;
use App\Services\Bookings\ReplaceReservation;
use App\Services\Bookings\ReservationState;
use DomainException;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class ReserveBooking
{
    public function __construct(private AgreementBook $agreements, private BookingPolicy $policy,
        private ReplaceReservation $replacement, private ExpireReservation $expiry, private BookingEvents $events, private AccessAudit $audit) {}

    /**
     * @param  list<int>  $units
     * @param  array<int,string>  $renewals
     * @return list<string>
     */
    public function execute(User $actor, TutoringRequest $request, int $revision, array $units, string $operationId, array $renewals = []): array
    {
        try {
            return DB::transaction(fn () => $this->agreements->open($actor, $request, null,
                function (AgreementState $state) use ($actor, $revision, $units, $operationId, $renewals) {
                    abort_unless($state->side === 'customer', 403);
                    abort_unless($state->active?->revision === $revision, 409);
                    $plan = BookingPlan::current($state);
                    $this->policy->assertUsable($state, $plan);
                    if (! $units || array_diff_key($renewals, array_flip($units)) || count(array_unique($units)) !== count($units)
                        || array_any($units, fn ($unit) => ! isset($plan->units[$unit]))) {
                        throw new DomainException('bkStale');
                    }
                    sort($units);
                    ksort($renewals);
                    $key = ['request_id' => $state->request->id, 'operation_id' => $operationId];
                    $scope = json_encode(compact('revision', 'units', 'renewals'), JSON_THROW_ON_ERROR);
                    $previous = DB::table('reservation_commands')->where($key)->first();
                    if ($previous) {
                        if (! DB::table('reservation_commands')->where($key)->whereRaw('scope = ?::jsonb', [$scope])->exists()) {
                            throw new DomainException('bkStale');
                        }

                        return json_decode($previous->result, true, flags: JSON_THROW_ON_ERROR);
                    }
                    $participants = BookingPlan::participants($state);
                    $this->expiry->due($participants);
                    $this->replacement->release($actor, $plan, $units);
                    $ids = [];
                    foreach ($units as $unit) {
                        $ids[] = $this->allocate($state, $plan, $unit, $operationId, $renewals[$unit] ?? null, $actor, $participants);
                    }

                    DB::table('reservation_commands')->insert($key + ['scope' => $scope, 'result' => json_encode($ids, JSON_THROW_ON_ERROR)]);

                    // Recheck the entire selection after the final, potentially blocking claim.
                    $stale = DB::table('reservation_attempts as t')->join('bookings as b', 't.booking_id', 'b.id')
                        ->join('booking_sessions as s', 's.booking_id', 'b.id')->where('b.request_id', $state->request->id)
                        ->where('t.operation_id', $operationId)->where(fn ($q) => $q->where('s.starts_at', '<=', now()->toISOString())
                        ->orWhere('t.expires_at', '<=', now()->toISOString()))->exists();
                    if ($stale) {
                        throw new DomainException('bkStale');
                    }

                    return $ids;
                }, writing: true), 3);
        } catch (DomainException $failure) {
            if ($failure->getMessage() === 'bkConflict' || $failure->getMessage() === 'bkReview') {
                $this->audit->record($actor, 'booking.refused', 'marketplace', $request->id, after: ['version' => $revision], outcome: 'failed');
            }
            throw $failure;
        }
    }

    /** @param list<int> $participants */
    private function allocate(AgreementState $state, BookingPlan $plan, int $unit, string $operation, ?string $renewal, User $actor, array $participants): string
    {
        $key = ['request_id' => $state->request->id, 'revision' => $plan->revision->revision, 'unit' => $unit];
        $booking = DB::table('bookings')->where($key)->lockForUpdate()->first();
        $before = $booking?->status;
        if ($booking) {
            $attempts = DB::table('reservation_attempts')->where('booking_id', $booking->id);
            if (in_array($before, ['reserved', 'voluntary', 'confirmed'], true)) {
                return $booking->public_id;
            }
            if ($before !== 'expired' || ! $renewal || (clone $attempts)->where('operation_id', $operation)->exists()
                || $attempts->orderByDesc('id')->value('public_id') !== $renewal) {
                throw new DomainException($before === 'expired' ? 'bkExpired' : 'bkReview');
            }
        } elseif ($renewal) {
            throw new DomainException('bkStale');
        }

        $lessons = array_intersect_key($plan->terms['lessons'], array_flip($plan->units[$unit]['lessons']));
        $first = $plan->interval($plan->units[$unit]['lessons'][0])[0];
        $created = now()->toImmutable();
        if ($first <= $created || ! Availability::advertisedPlan($state->offer->tutor_id, $state->requirements->format, $lessons)) {
            throw new DomainException('bkUnavailable');
        }
        $expiry = null;
        $status = $state->voluntary ? 'voluntary' : 'reserved';
        if (! $state->voluntary) {
            $minutes = BookingPlan::holdMinutes() ?? throw new DomainException('bkPolicy');
            $expiry = $created->addMinutes(min($minutes, (int) $created->diffInMinutes($first) + 1))->min($first);
        }

        if (! $booking) {
            $id = DB::table('bookings')->insertGetId($key + ['edition' => $plan->revision->edition, 'status' => $status]);
            $booking = DB::table('bookings')->where('id', $id)->firstOrFail();
        } else {
            ReservationState::advance($booking, $status);
        }
        $attempt = DB::table('reservation_attempts')->insertGetId(['booking_id' => $booking->id, 'operation_id' => $operation,
            'status' => $status, 'created_at' => $created->toISOString(), 'expires_at' => $expiry?->toISOString()]);
        foreach ($plan->units[$unit]['lessons'] as $index) {
            $session = $this->session($booking, $index, $plan, $before === 'expired');
            ClaimSchedule::insert($session, $attempt, $participants);
        }
        $this->events->record($booking, $actor, $status, $before);

        return $booking->public_id;
    }

    private function session(stdClass $booking, int $index, BookingPlan $plan, bool $renew): stdClass
    {
        [$start, $end] = $plan->interval($index);
        $key = ['booking_id' => $booking->id, 'occurrence' => $index];
        $times = ['starts_at' => $start->toISOString(), 'ends_at' => $end->toISOString()];
        if ($renew) {
            // A renewal reviews the signed times anew. Never silently carry over a later move.
            DB::table('booking_sessions')->where($key)->update($times + ['version' => DB::raw('version+1')]);
        } else {
            DB::table('booking_sessions')->insert($key + $times + ['timezone' => 'Africa/Addis_Ababa']);
        }

        return DB::table('booking_sessions')->where($key)->firstOrFail();
    }
}
