<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use Illuminate\Support\Facades\DB;
use stdClass;

final class ReservationState
{
    /** Caller holds the booking lock. A new attempt always advances the same booking version. */
    public static function advance(stdClass $booking, string $status, ?int $attemptId = null): void
    {
        if ($attemptId !== null) {
            DB::table('reservation_attempts')->where('id', $attemptId)->update(['status' => $status]);
        }
        $booking->status = $status;
        $booking->version++;
        DB::table('bookings')->where('id', $booking->id)->update(['status' => $status, 'version' => $booking->version]);
    }

    public static function close(stdClass $booking, int $attemptId, string $status): void
    {
        self::release($attemptId);
        self::invalidate($attemptId);
        self::advance($booking, $status, $attemptId);
    }

    public static function release(int $attemptId, ?int $sessionId = null): void
    {
        DB::table('participant_claims')->where('attempt_id', $attemptId)->whereNull('released_at')
            ->when($sessionId, fn ($q) => $q->where('session_id', $sessionId))->update(['released_at' => now()]);
    }

    public static function invalidate(int $attemptId, ?int $sessionId = null): void
    {
        DB::table('schedule_changes')->where('attempt_id', $attemptId)->where('status', 'pending')
            ->when($sessionId, fn ($q) => $q->where('session_id', $sessionId))
            ->update(['status' => 'cancelled', 'decided_at' => now()]);
    }
}
