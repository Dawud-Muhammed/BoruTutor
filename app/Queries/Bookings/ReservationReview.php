<?php

declare(strict_types=1);

namespace App\Queries\Bookings;

use App\Data\AgreementState;
use App\Data\BookingPlan;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Policies\BookingPolicy;
use App\Queries\Agreements\AgreementParties;
use App\Queries\Scheduling\Availability;
use App\Services\Agreements\AgreementBook;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final readonly class ReservationReview
{
    public function __construct(private AgreementBook $agreements, private AgreementParties $parties, private BookingPolicy $policy) {}

    /** @return array<string,mixed> */
    public function read(User $actor, TutoringRequest $request): array
    {
        return $this->agreements->open($actor, $request, null, function (AgreementState $state) {
            abort_unless($state->side === 'customer', 403);
            $plan = BookingPlan::current($state);
            $minutes = $state->voluntary ? null : BookingPlan::holdMinutes();
            $blocked = ! $minutes && ! $state->voluntary ? 'bkPolicy' : null;
            try {
                $this->policy->assertUsable($state, $plan);
            } catch (DomainException $failure) {
                $blocked = $failure->getMessage();
            }
            $bookings = DB::table('bookings as b')->join('reservation_attempts as t', 't.booking_id', 'b.id')
                ->where('b.request_id', $state->request->id)->where('b.revision', $plan->revision->revision)
                ->orderBy('t.id')->get(['b.unit', 'b.public_id', 'b.status', 't.status as attempt_status', 't.expires_at', 't.public_id as attempt'])->keyBy('unit');
            $open = Availability::openIndexes($state->offer->tutor_id, $state->requirements->format,
                $plan->terms['lessons'], $plan->revision->replaces && $bookings->isEmpty() ? $state->request->id : null, array_slice(BookingPlan::participants($state), 1));
            $units = [];
            foreach ($plan->units as $i => $unit) {
                $row = $bookings->get($i);
                $renew = $row?->status === 'expired' || ($row?->attempt_status === 'reserved' && now()->gte($row->expires_at));
                $sessions = [];
                foreach ($unit['lessons'] as $index) {
                    [$start,$end] = $plan->interval($index);
                    $sessions[] = ['session' => $index, 'startsAt' => $start->toISOString(), 'endsAt' => $end->toISOString(),
                        'allocation' => $plan->quote['allocations'][$index]];
                }
                $available = now()->lt($sessions[0]['startsAt']) && array_diff($unit['lessons'], $open) === [];
                $units[] = ['unit' => $i, 'total' => $unit['total'], 'sessions' => $sessions, 'available' => $available,
                    'blocked' => $blocked, 'booking' => $renew ? null : $row?->public_id, 'renewal' => $renew ? $row->attempt : null];
            }
            $v = $state->requirements;

            return json_decode(Crypt::decryptString($plan->revision->names), true, flags: JSON_THROW_ON_ERROR) + [
                'agreement' => $state->request->public_id, 'revision' => $plan->revision->revision, 'role' => $state->side,
                'title' => $v->title, 'kind' => $v->kind, 'format' => $v->format, 'area' => $v->area, 'timezone' => $v->timezone,
                'learners' => $this->parties->source($state)['learners'], 'conditions' => $plan->quote['conditions']['terms'],
                'total' => $plan->revision->total, 'expiryMinutes' => $minutes, 'units' => $units,
            ];
        });
    }
}
