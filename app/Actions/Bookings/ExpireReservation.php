<?php

declare(strict_types=1);

namespace App\Actions\Bookings;

use App\Services\Bookings\BookingEvents;
use App\Services\Bookings\ReservationState;
use Illuminate\Support\Facades\DB;

final readonly class ExpireReservation
{
    public function __construct(private BookingEvents $events) {}

    public function execute(int $attemptId): bool
    {
        return DB::transaction(function () use ($attemptId) {
            // The lookup and booking lock share a round trip. Always lock the attempt second.
            $owner = DB::table('reservation_attempts')->select('booking_id')->where('id', $attemptId);
            $booking = DB::table('bookings')->where('id', $owner)->lockForUpdate()->firstOrFail();
            $attempt = DB::table('reservation_attempts')->where('id', $attemptId)->lockForUpdate()->firstOrFail();
            if (! in_array($booking->status, ['reserved', 'review'], true) || $attempt->status !== 'reserved' || now()->lt($attempt->expires_at)) {
                return false;
            }

            $before = $booking->status;
            ReservationState::close($booking, $attemptId, 'expired');
            $this->events->record($booking, null, 'expired', $before);

            return true;
        }, 3);
    }

    /** @param list<int> $participants When reserving, reclaim only stale holds involving these people. */
    public function due(array $participants = [], ?int $booking = null, ?int $except = null): int
    {
        $ids = DB::table('reservation_attempts as t')->where('t.status', 'reserved')->where('t.expires_at', '<=', now()->toISOString())
            ->when($except, fn ($q) => $q->where('t.id', '<>', $except))
            ->when($booking, fn ($q) => $q->where('t.booking_id', $booking))
            ->when($participants, fn ($q) => $q->whereExists(DB::table('participant_claims as p')
                ->whereColumn('p.attempt_id', 't.id')->whereIn('p.participant_id', $participants)->whereNull('released_at')))
            ->orderBy('t.expires_at')->orderBy('t.id')->when(! $participants, fn ($q) => $q->limit(100))->pluck('t.id');
        $count = 0;
        foreach ($ids as $id) {
            $count += (int) $this->execute($id);
        }

        return $count;
    }
}
