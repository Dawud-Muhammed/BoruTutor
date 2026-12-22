<?php

declare(strict_types=1);

namespace App\Actions\Bookings;

use App\Data\AgreementState;
use App\Data\BookingPlan;
use App\Models\User;
use App\Policies\BookingPolicy;
use App\Services\Bookings\BookingEvents;
use App\Services\Bookings\BookingLock;
use App\Services\Bookings\ReservationState;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class CancelBooking
{
    public function __construct(private BookingLock $lock, private BookingEvents $events) {}

    public function execute(User $actor, string $publicId, int $version, string $reason, ?int $session = null): void
    {
        abort_if(trim($reason) === '', 422);
        $this->lock->update($actor, $publicId, $version, function (AgreementState $state, BookingPlan $plan, stdClass $booking, stdClass $attempt) use ($actor, $reason, $session) {
            $current = DB::table('booking_sessions')->where('booking_id', $booking->id)->whereNull('cancelled_at')->orderBy('id')->lockForUpdate()->get();
            $scope = $session === null ? $current : $current->whereStrict('occurrence', $session);
            if ($scope->isEmpty() || $scope->contains(fn ($row) => now()->gte($row->starts_at))) {
                throw new DomainException('bkStale');
            }
            $partial = $scope->count() < $current->count();
            $before = $booking->status;
            $review = ! BookingPolicy::canCancel($before, $plan->revision->conditions) || ($partial && $before !== 'voluntary');
            $sessionId = $session === null ? null : $scope->first()->id;
            DB::table('booking_cancellations')->insert(['booking_id' => $booking->id, 'session_id' => $sessionId,
                'attempt_id' => $attempt->id, 'actor_id' => $actor->id, 'reason' => Crypt::encryptString($reason),
                'previous_status' => $before, 'schedule' => $scope->values()->toJson(), 'review' => $review]);

            if ($review) {
                ReservationState::invalidate($attempt->id);
                // An unfunded cancellation review cannot extend an unpaid hold.
                ReservationState::advance($booking, 'review', $before === 'reserved' ? null : $attempt->id);
            } else {
                DB::table('booking_sessions')->whereIn('id', $scope->pluck('id'))->update(['cancelled_at' => now(), 'version' => DB::raw('version+1')]);
                ReservationState::release($attempt->id, $sessionId);
                ReservationState::invalidate($attempt->id, $sessionId);
                ReservationState::advance($booking, $partial ? $before : 'cancelled', $attempt->id);
            }
            $this->events->record($booking, $actor, $review ? 'review' : 'cancelled', $before);
        });
    }
}
