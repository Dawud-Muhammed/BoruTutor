<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\Bookings\CancelBooking;
use App\Actions\Bookings\ChangeSchedule;
use App\Actions\Bookings\ExpireReservation;
use App\Actions\Bookings\ReserveBooking;
use App\Actions\Bookings\SimulateCollection;
use App\Models\User;
use App\Services\Access\AccessAudit;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class DemoBookings
{
    // Customer, one or two lessons (ISO weekday and Addis time), outcome, roster and tutor.
    private const CASES = [
        'Guardian geometry' => ['hana', [[1, '10:00']], 'reserved', 'linked'],
        'Family mechanics' => ['guardian', [[5, '10:00']], 'reserved', 'family'],
        'Separate lessons' => ['hana', [[1, '09:00'], [4, '09:00']], 'separate'],
        'B-17 weekly lessons' => ['hana', [[2, '16:00'], [4, '16:00']], 'reserved'],
        'Free mathematics' => ['hana', [[5, '11:00']], 'free'],
        'Physics workshop' => ['sami', [[2, '12:00']], 'propose', 'group'],
        'Functions' => ['liya', [[5, '12:00']], 'reserved', 'self', 'math-03'],
        'Simultaneous equations' => ['kebede', [[4, '12:00']], 'reserved', 'self', 'math-03'],
        'Five physics learners' => ['sami', [[4, '12:00']], 'ready', 'group'],
        'Moved geometry' => ['ruth', [[1, '15:00']], 'accept'],
        'Original graphs' => ['liya', [[2, '15:00']], 'decline'],
        'Cancelled algebra' => ['abel', [[1, '18:00']], 'cancel'],
        'Funded example' => ['ruth', [[5, '14:00']], 'confirmed'],
        'Cancellation review' => ['abel', [[4, '17:00']], 'review'],
        'Renewal example' => ['ruth', [[4, '14:00']], 'renew'],
        'Expiry example' => ['ruth', [[4, '15:00']], 'expire'],
        'Late result' => ['ruth', [[5, '09:00']], 'late'],
        'Released time' => ['abel', [[5, '09:00']], 'reserved'],
        'Graph practice' => ['liya', [[2, '09:00']], 'ready'],
        'Second tutor' => ['hana', [[2, '09:00']], 'ready', 'self', 'math-03'],
        'Learning algebra' => ['hybrid', [[2, '09:00']], 'ready', 'self', 'math-03'],
        'Race one' => ['abel', [[5, '15:00']], 'ready'],
        'Race two' => ['ruth', [[5, '15:00']], 'ready'],
        'Revised plan' => ['hana', [[5, '17:00']], 'replacement'],
        'Family equations' => ['guardian', [[2, '10:00']], 'ready', 'family'],
        'Tuesday algebra' => ['hana', [[2, '09:00']], 'reserved'],
        'Wednesday algebra' => ['ruth', [[3, '14:00']], 'ready'],
        'Individual mathematics' => ['hana', [[3, '16:00']], 'ready', 'linked'],
        'Deadline practice' => ['liya', [[1, '14:00']], 'deadline'],
        'Next in line' => ['abel', [[1, '14:00']], 'ready'],
    ];

    /** @param array<string,User> $users */
    public function create(array $users, bool $preview): string
    {
        DemoEnvironment::credentialsPath();
        if (! DB::transactionLevel()) {
            throw new DomainException('Use the isolated demonstration launcher.');
        }
        if (DB::table('access_events')->where('action', 'demo.bookings')->exists()) {
            return 'Kept fictional schedules and decisions, including expired attempts.';
        }
        if ($preview) {
            return 'Would add fictional teaching schedules and simulated outcomes. No money moves.';
        }

        $plans = new DemoBookingPlans($users);
        $reserve = app(ReserveBooking::class);
        $collection = app(SimulateCollection::class);
        $late = null;
        foreach (self::CASES as $title => $case) {
            [$key,$slots,$mode] = $case;
            $customer = $users[$key];
            $tutor = $users[$case[4] ?? 'hybrid'];
            $request = $plans->accepted($title, $customer, $tutor, $slots, $case[3] ?? 'self', $mode);
            if (in_array($mode, ['ready', 'replacement'], true)) {
                continue;
            }
            $expired = in_array($mode, ['expire', 'renew', 'late'], true);
            $units = $mode === 'separate' ? [0, 1] : [0];
            $original = config('scheduling.hold_minutes');
            try {
                if ($mode === 'deadline' || $expired) {
                    config(['scheduling.hold_minutes' => $expired ? 1 : 5]);
                }
                $allocate = fn () => $reserve->execute($customer, $request, 1, $units, (string) Str::uuid());
                [$id] = $expired ? CarbonImmutable::withTestNow(now()->subMinutes(2), $allocate) : $allocate();
            } finally {
                config(['scheduling.hold_minutes' => $original]);
            }
            $attempt = DB::table('reservation_attempts')->where('booking_id', DB::table('bookings')->where('public_id', $id)->value('id'))->sole();
            if ($expired) {
                if (! app(ExpireReservation::class)->execute($attempt->id)) {
                    throw new DomainException('Expected a due test reservation.');
                }
                if ($mode === 'renew') {
                    $reserve->execute($customer, $request, 1, [0], (string) Str::uuid(), [0 => $attempt->public_id]);
                }
                if ($mode === 'late') {
                    $late = $attempt->id;
                }
            }
            if (in_array($mode, ['confirmed', 'review'], true)) {
                $collection->execute($attempt->id, 'fictional-'.$mode);
            }
            if (in_array($mode, ['cancel', 'review'], true)) {
                $version = DB::table('bookings')->where('public_id', $id)->value('version');
                app(CancelBooking::class)->execute($customer, $id, $version, 'Class activity at the same time.');
            }
            if (in_array($mode, ['propose', 'accept', 'decline'], true)) {
                $this->move($tutor, $customer, $id, $plans->monday, $mode);
            }
        }
        if ($late === null || $collection->execute($late, 'fictional-late-credit') !== 'review') {
            throw new DomainException('Unexpected late result for the expired attempt.');
        }
        app(AccessAudit::class)->record($users['owner'], 'demo.bookings', 'marketplace');

        return 'Added teaching examples for the week of '.$plans->monday->toDateString().'. Financial results are simulated. No money moved.';
    }

    private function move(User $tutor, User $customer, string $id, CarbonImmutable $monday, string $mode): void
    {
        $change = app(ChangeSchedule::class);
        $change->execute($tutor, $id, [
            'operation' => 'propose', 'version' => 1, 'session' => 0, 'reason' => 'Could we meet at this time?',
            'date' => $monday->addDays(4)->toDateString(), 'time' => match ($mode) {
                'propose' => '12:00','accept' => '13:00',default => '17:00'
            },
        ]);
        if ($mode !== 'propose') {
            $pending = DB::table('schedule_changes as c')->join('booking_sessions as s', 's.id', 'c.session_id')
                ->join('bookings as b', 'b.id', 's.booking_id')->where('b.public_id', $id)->sole(['c.public_id', 'b.version']);
            $change->execute($customer, $id, ['operation' => $mode, 'version' => $pending->version, 'change' => $pending->public_id]);
        }
    }
}
