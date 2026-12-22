<?php

declare(strict_types=1);

namespace App\Queries\Bookings;

use App\Data\BookingPlan;
use App\Models\User;
use App\Policies\BookingPolicy;
use App\Queries\Messaging\ConversationContexts;
use App\Queries\Scheduling\Availability;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class BookingDetails
{
    public function __construct(private ConversationContexts $conversations) {}

    /** @return array<string,mixed> */
    public function project(User $actor, stdClass $row, string $role): array
    {
        $plan = new BookingPlan($row);
        $parties = in_array($role, ['customer', 'tutor'], true);
        $current = DB::table('agreement_finalizations')->where('request_id', $row->request_id)->max('edition') === $row->edition;
        $canManage = $parties && $current && in_array($row->status, ['reserved', 'confirmed', 'voluntary'], true);
        $names = json_decode(Crypt::decryptString($row->names), true, flags: JSON_THROW_ON_ERROR);
        $financial = $parties || $role === 'payer';
        $learners = [];
        if ($parties) {
            foreach (DB::table('request_requirements')->where('revision_id', $row->roster)->orderBy('user_id')->orderBy('subject')->get() as $pair) {
                $learners[$pair->user_id] ??= ['number' => count($learners) + 1, 'pairs' => []];
                $learners[$pair->user_id]['pairs'][] = ['subject' => $pair->subject, 'grade' => $pair->grade];
            }
        }
        $attempts = DB::table('reservation_attempts')->where('booking_id', $row->id)->orderByDesc('id')->get();
        $deadline = $attempts->first()->status === 'reserved' ? $attempts->first()->expires_at : null;
        $sessions = [];
        foreach (DB::table('booking_sessions')->where('booking_id', $row->id)->orderBy('starts_at')->get() as $session) {
            $index = $session->occurrence;
            $alternatives = [];
            if ($canManage && ! $session->cancelled_at && count($sessions) < 5 && now()->lt($session->starts_at)) {
                $alternatives = Availability::openings($row->tutor_id, $row->format, $plan->terms['lessons'][$index]['minutes'],
                    $plan->terms['start'], $plan->terms['end'], $session->id, array_keys($learners), $deadline);
            }
            $sessions[] = ['session' => $index, 'startsAt' => Date::parse($session->starts_at)->toISOString(),
                'endsAt' => Date::parse($session->ends_at)->toISOString(), 'cancelled' => (bool) $session->cancelled_at,
                'alternatives' => $alternatives] + ($financial ? ['allocation' => $plan->quote['allocations'][$index]] : []);
        }

        $context = in_array($row->status, ['confirmed', 'voluntary'], true)
            ? $this->conversations->actions($actor, 'booking', [$row->id])[$row->id] ?? null
            : null;

        return ['messageContext' => $context, 'agreement' => $row->agreement, 'revision' => $row->revision, 'role' => $role, 'tutor' => $names['tutor'],
            'title' => $row->title, 'kind' => $row->kind, 'format' => $row->format, 'area' => $row->area, 'timezone' => $row->timezone,
            'version' => $row->version, 'unit' => $row->unit, 'status' => $row->status, 'start' => $plan->terms['start'], 'end' => $plan->terms['end'],
            'serverNow' => now()->toISOString(), 'expiresAt' => $deadline ? Date::parse($deadline)->toISOString() : null,
            'canManage' => $canManage, 'canCancel' => $canManage && BookingPolicy::canCancel($row->status, $row->conditions),
            'canRenew' => $role === 'customer' && $current && $row->status === 'expired', 'sessions' => $sessions]
            + ($financial ? ['total' => $plan->units[$row->unit]['total'], 'conditions' => $plan->quote['conditions']['terms']] : [])
            + ($parties ? $names + ['learners' => array_values($learners), 'changes' => $this->changes($row, array_keys($learners)), 'cancellations' => $this->cancellations($row),
                'attempts' => $attempts->map(fn ($attempt) => ['status' => $attempt->status, 'createdAt' => Date::parse($attempt->created_at)->toISOString()])->all()] : []);
    }

    /** @param list<int> $learners
     * @return array<int,array<string,mixed>> */
    private function changes(stdClass $row, array $learners): array
    {
        $changes = DB::table('schedule_changes as c')->join('booking_sessions as s', 's.id', 'c.session_id')
            ->where('c.booking_id', $row->id)->orderByDesc('c.id')->get(['c.*', 's.occurrence']);
        $available = Availability::openChanges($row->tutor_id, $row->format, $learners, $changes);

        return $changes->map(function ($change) use ($row, $available) {
            $start = Date::parse($change->proposed_start);
            $end = Date::parse($change->proposed_end);

            return ['id' => $change->public_id, 'session' => $change->occurrence, 'status' => $change->status,
                'proposer' => $change->proposer_id === $row->customer_id ? 'customer' : 'tutor',
                'startsAt' => Date::parse($change->starts_at)->toISOString(), 'endsAt' => Date::parse($change->ends_at)->toISOString(),
                'proposedStart' => $start->toISOString(), 'proposedEnd' => $end->toISOString(), 'createdAt' => Date::parse($change->created_at)->toISOString(),
                'reason' => $change->reason ? Crypt::decryptString($change->reason) : null,
                'available' => $change->status === 'pending' && isset($available[$change->occurrence])];
        })->all();
    }

    /** @return array<int,array<string,mixed>> */
    private function cancellations(stdClass $row): array
    {
        return DB::table('booking_cancellations as c')->leftJoin('booking_sessions as s', 's.id', 'c.session_id')
            ->where('c.booking_id', $row->id)->orderByDesc('c.id')->get(['c.*', 's.occurrence'])
            ->map(fn ($cancel) => ['session' => $cancel->occurrence, 'review' => $cancel->review,
                'reason' => Crypt::decryptString($cancel->reason), 'createdAt' => Date::parse($cancel->created_at)->toISOString()])->all();
    }
}
