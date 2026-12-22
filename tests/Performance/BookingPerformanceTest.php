<?php

declare(strict_types=1);

namespace Tests\Performance;

use App\Actions\Bookings\ExpireReservation;
use App\Actions\Bookings\ReserveBooking;
use App\Queries\Bookings\BookingCalendar;
use App\Queries\Scheduling\Availability;
use Carbon\CarbonImmutable;
use Database\Factories\BookingPlanFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Bookings\BookingScenarios;
use Tests\TestCase;

/** Opt in on the disposable PostgreSQL database. Measure the real Actions, encrypted queue writes and scoped reads. */
final class BookingPerformanceTest extends TestCase
{
    use BookingScenarios, MeasuresDatabaseOperations, RefreshDatabase;

    public function test_calendar_costs_with_two_teachers_sharing_the_week_and_a_study_group(): void
    {
        $this->setupWeek();
        $other = $this->additionalTutor();
        $leader = $this->participant('Sami', 'basic');
        $group = $this->team($leader, $this->participant('Miki', 'basic'), $this->participant('Tedi', 'basic'));
        $customers = [$leader];
        foreach (range(1, 7) as $i) {
            $customers[] = $this->participant("Learner $i");
        }
        $ready = $this->agreed(meetings: [[4, '15:00']]);
        $id = $this->reserve($this->agreed());
        $proposal = $this->propose($id);
        $period = 0;
        $calendar = app(BookingCalendar::class);
        $from = $this->monday->toDateString();
        $to = $this->monday->addDays(27)->toDateString();
        $counts = [];
        foreach ([1, 13, 26] as $periods) {
            while ($period < $periods) {
                $start = $this->monday->addWeeks(4 * $period++);
                foreach ($customers as $i => $customer) {
                    $time = ['08:00', '10:00', '12:00', '16:00'][$i % 4];
                    $request = $i === 0 ? $this->forTeam($group) : null;
                    $r = $this->agreed($customer, $i < 4 ? $this->tutor : $other, request: $request, terms: $this->period($start, $time));
                    $this->reserve($r);
                }
            }
            $sessions = $periods * 8 * 12 + 1;
            $this->assertDatabaseCount('booking_sessions', $sessions);
            DB::statement('ANALYZE bookings, booking_sessions, reservation_attempts, participant_claims');
            $operations = [
                'teacher' => fn () => $calendar->page($this->tutor, $from, $to),
                'group' => fn () => $calendar->page($leader, $from, $to),
                'openings' => fn () => Availability::openings($this->tutor->id, 'formatOnline', 60, $from, $to),
                'reserve' => fn () => app(ReserveBooking::class)->execute($this->customer, $ready, 1, [0], (string) Str::uuid()),
                'swap' => fn () => $this->answer($id, $proposal),
                'expire' => fn () => CarbonImmutable::withTestNow(now()->addHours(2), fn () => app(ExpireReservation::class)->due()),
            ];
            foreach ($operations as $name => $operation) {
                [$time,$queries,$bytes,$log,$result] = $this->measure($operation);
                if ($name === 'expire') {
                    self::assertSame(min(100, $periods * 8 + 1), $result);
                } else {
                    $counts[$name] ??= $queries;
                    self::assertSame($counts[$name], $queries);
                }
                if ($name === 'teacher' || $name === 'group') {
                    self::assertCount($name === 'teacher' ? 49 : 12, $result['items']);
                }
                fwrite(STDOUT, sprintf("%s sessions=%d queries=%d median=%.2fms json=%dB\n", $name, $sessions, $queries, $time, $bytes));
                if ($periods === 26 && in_array($name, ['teacher', 'openings', 'expire'], true)) {
                    $this->explain($log, '/booking_sessions|participant_claims|reservation_attempts/');
                }
            }
        }
    }

    private function period(CarbonImmutable $start, string $time): array
    {
        $terms = BookingPlanFactory::make($start, [[2, $time]]);
        $terms['frequency'] = 3;
        $terms['end'] = $start->addDays(27)->toDateString();
        $lesson = $terms['lessons'][0];
        $terms['lessons'] = [];
        foreach (range(0, 3) as $week) {
            foreach ([1, 2, 3] as $offset) {
                $terms['lessons'][] = ['date' => $start->addWeeks($week)->addDays($offset)->toDateString()] + $lesson;
            }
        }

        return $terms;
    }
}
