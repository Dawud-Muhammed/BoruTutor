<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use App\Data\BookingPlan;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Called inside the new reservation transaction. No transfer of payment or time by implication. */
final readonly class ReplaceReservation
{
    public function __construct(private BookingEvents $events) {}

    /** @param list<int> $selected */
    public function release(User $actor, BookingPlan $plan, array $selected): void
    {
        $revision = $plan->revision;
        if (! $revision->replaces) {
            return;
        }
        $previous = DB::table('bookings')->where('request_id', $revision->request_id)
            ->where('edition', '<', $revision->edition)->whereNotIn('status', ['expired', 'replaced', 'cancelled'])
            ->orderBy('id')->lockForUpdate()->get();
        if ($previous->isEmpty()) {
            return;
        }
        $old = new BookingPlan(DB::table('agreement_revisions')->where('request_id', $revision->request_id)
            ->where('revision', $revision->replaces)->firstOrFail());
        // Only an unambiguous time-only replacement maps by sealed unit and occurrence position.
        if ($old->quote !== $plan->quote || $old->revision->consent_id !== $revision->consent_id
            || $old->revision->participation_id !== $revision->participation_id
            || array_column($old->terms['lessons'], 'minutes') !== array_column($plan->terms['lessons'], 'minutes')
            || array_diff($previous->pluck('unit')->all(), $selected)
            || DB::table('booking_sessions')->whereIn('booking_id', $previous->pluck('id'))
                ->where(fn ($q) => $q->whereNotNull('cancelled_at')->orWhere('starts_at', '<=', now()))->exists()) {
            throw new DomainException('bkReview');
        }
        foreach ($previous as $booking) {
            if ($booking->revision !== $revision->replaces || ! in_array($booking->status, ['reserved', 'voluntary'], true)) {
                throw new DomainException('bkReview');
            }
            $attempt = DB::table('reservation_attempts')->where('booking_id', $booking->id)
                ->where('status', $booking->status)->lockForUpdate()->sole();
            $before = $booking->status;
            ReservationState::close($booking, $attempt->id, 'replaced');
            $this->events->record($booking, $actor, 'replaced', $before);
        }
    }
}
