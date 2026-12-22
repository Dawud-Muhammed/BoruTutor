<?php

declare(strict_types=1);

namespace App\Actions\Bookings;

use App\Services\Bookings\ReservationState;
use Illuminate\Support\Facades\DB;

/** Scheduling decision for isolated synthetic evidence. No HTTP route, provider or money movement. */
final readonly class SimulateCollection
{
    public function __construct(private ExpireReservation $expiry) {}

    public function execute(int $attemptId, string $credit): string
    {
        abort_unless(app()->environment('testing') && DB::scalar("select current_database()='borututor_test' and current_user='borututor_test' and session_user='borututor_test'", [], false), 403);

        return DB::transaction(function () use ($attemptId, $credit) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['demo.credit.'.$credit]);
            $existing = DB::table('collection_simulations')->where('credit', $credit)->first();
            if ($existing) {
                abort_unless($existing->attempt_id === $attemptId, 409);

                return $existing->outcome;
            }
            $id = DB::table('reservation_attempts')->where('id', $attemptId)->value('booking_id');
            $request = DB::table('bookings')->where('id', $id)->value('request_id');
            DB::table('tutoring_requests')->where('id', $request)->lockForUpdate()->firstOrFail();
            $active = DB::table('agreement_finalizations')->where('request_id', $request)->max('edition');
            $booking = DB::table('bookings')->where('id', $id)->lockForUpdate()->firstOrFail();
            $attempt = DB::table('reservation_attempts')->where('id', $attemptId)->lockForUpdate()->firstOrFail();
            $outcome = 'review';
            if ($active === $booking->edition && $booking->status === 'reserved' && $attempt->status === 'reserved' && ! $this->expiry->execute($attemptId)) {
                ReservationState::advance($booking, 'confirmed', $attemptId);
                $outcome = 'confirmed';
            }
            DB::table('collection_simulations')->insert(['attempt_id' => $attemptId, 'credit' => $credit, 'outcome' => $outcome]);

            return $outcome;
        }, 3);
    }
}
