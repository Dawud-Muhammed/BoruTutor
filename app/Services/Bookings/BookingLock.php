<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use App\Data\AgreementState;
use App\Data\BookingPlan;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Policies\BookingPolicy;
use App\Services\Agreements\AgreementBook;
use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class BookingLock
{
    public function __construct(private AgreementBook $agreements, private BookingPolicy $policy) {}

    /** @param Closure(AgreementState,BookingPlan,stdClass,stdClass):void $operation */
    public function update(User $actor, string $publicId, int $version, Closure $operation): void
    {
        $ref = DB::table('bookings')->where('public_id', $publicId)->firstOrFail();
        $request = TutoringRequest::whereKey($ref->request_id)->firstOrFail();
        DB::transaction(function () use ($actor, $request, $ref, $operation, $version) {
            $this->agreements->open($actor, $request, null, function (AgreementState $state) use ($ref, $operation, $version) {
                $booking = DB::table('bookings')->where('id', $ref->id)->lockForUpdate()->firstOrFail();
                if ($booking->version !== $version || $state->active?->revision !== $booking->revision) {
                    throw new DomainException('bkStale');
                }
                if (! in_array($booking->status, ['reserved', 'voluntary', 'confirmed'], true)) {
                    throw new DomainException($booking->status === 'expired' ? 'bkExpired' : 'bkReview');
                }
                $attempt = DB::table('reservation_attempts')->where('booking_id', $booking->id)
                    ->where('status', $booking->status)->lockForUpdate()->sole();
                if ($booking->status === 'reserved' && now()->gte($attempt->expires_at)) {
                    throw new DomainException('bkExpired');
                }
                $plan = BookingPlan::current($state);
                $this->policy->assertUsable($state, $plan);
                $operation($state, $plan, $booking, $attempt);
            }, writing: true);
        }, 3);
    }
}
