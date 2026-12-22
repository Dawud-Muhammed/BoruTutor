<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Actions\Bookings\CancelBooking;
use App\Actions\Bookings\ExpireReservation;
use App\Actions\Bookings\SimulateCollection;
use App\Jobs\DeliverNotification;
use Carbon\CarbonImmutable;
use Closure;
use DomainException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BookingIntegrityTest extends TestCase
{
    use BookingScenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setupWeek();
    }

    public function test_postgresql_enforces_finite_half_open_nonempty_ranges_and_active_overlap(): void
    {
        $constraint = DB::scalar("select pg_get_constraintdef(oid) from pg_constraint where conname='participant_busy' and conrelid='participant_claims'::regclass");
        self::assertStringContainsString('EXCLUDE USING gist (participant_id WITH =, occupied_range WITH &&)', $constraint);
        self::assertStringContainsString('released_at IS NULL', $constraint);
        $this->reserve($this->agreed());
        $this->reserve($this->agreed(meetings: [[2, '10:00']]));
        $claims = DB::table('participant_claims')->where('participant_id', $this->tutor->id)->orderBy('id')->get();
        self::assertCount(2, $claims);
        $left = $this->monday->addDay()->setTime(9, 0);
        $right = $left->addHour();
        self::assertTrue(DB::scalar('select ?::tstzrange = tstzrange(?, ?, \'[)\') and ?::tstzrange -|- ?::tstzrange', [
            $claims[0]->occupied_range, $left->toIso8601String(), $right->toIso8601String(), $claims[0]->occupied_range, $claims[1]->occupied_range,
        ]));
        DB::table('participant_claims')->where('id', $claims[1]->id)->update(['released_at' => now()]);
        $claim = array_intersect_key((array) $claims[1], array_flip(['participant_id', 'session_id', 'attempt_id', 'booking_id']));
        $insert = fn (string $range) => DB::table('participant_claims')->insert($claim + ['occupied_range' => $range]);
        $date = $left->toDateString();
        foreach ([['08:30', '09:30'], ['09:30', '10:30'], ['09:15', '09:45'], ['08:00', '11:00'], ['09:00', '10:00']] as [$start,$end]) {
            $this->sqlFailure(fn () => $insert("[$date $start+03,$date $end+03)"), '23P01');
        }
        foreach (['empty', "(,$date 11:00+03)", "[$date 10:00+03,)", "[$date 10:00+03,infinity)", "[$date 10:00+03,$date 11:00+03]", "($date 10:00+03,$date 11:00+03)", "[$date 10:00+03,$date 10:00+03)"] as $invalid) {
            $this->sqlFailure(fn () => $insert($invalid), '23514');
        }
        $this->sqlFailure(fn () => $insert("[$date 11:00+03,$date 10:00+03)"), '22000');
        $this->sqlFailure(fn () => $insert('[nonsense,tomorrow)'), '22007');
        $insert($claims[1]->occupied_range);
        $this->sqlFailure(fn () => $insert("[$date 11:00+03,$date 12:00+03)"), '23505');
        self::assertCount(4, $this->activeClaims());
    }

    public function test_one_unavailable_learner_rolls_back_the_tutor_and_four_other_learners_then_all_six_can_reserve(): void
    {
        $leader = $this->participant('Sami', 'basic');
        $members = array_map(fn ($name) => $this->participant($name, 'basic'), ['Hana', 'Liya', 'Abel', 'Kebede']);
        $group = $this->team($leader, ...$members);
        $r = $this->agreed(customer: $leader, request: $this->forTeam($group));
        $other = $this->reserve($this->agreed($members[3], $this->additionalTutor()));
        $previous = $this->activeClaims();
        $jobs = DB::table('jobs')->count();
        // PostgreSQL sequence advances survive rollback. A sixth allocated id is
        // evidence that the database attempted the final learner after five rows.
        $sequence = fn () => DB::scalar("select currval(pg_get_serial_sequence('participant_claims','id'))");
        $before = $sequence();
        $this->conflict(fn () => $this->reserve($r));
        self::assertSame(6, $sequence() - $before);
        self::assertSame($previous, $this->activeClaims());
        $this->assertDatabaseCount('jobs', $jobs);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('reservation_attempts', 1);
        $this->assertDatabaseCount('booking_sessions', 1);
        $this->assertDatabaseCount('participant_claims', 2);
        $this->assertDatabaseCount('collection_simulations', 0);
        $this->assertDatabaseHas('agreement_finalizations', ['request_id' => $r->id, 'revision' => 1]);
        app(CancelBooking::class)->execute($members[3], $other, 1, 'I need the study group time.');
        $this->reserve($r);
        self::assertEqualsCanonicalizing([$this->tutor->id, $leader->id, ...array_column($members, 'id')], array_column($this->activeClaims(), 'participant_id'));
    }

    public function test_failed_second_unit_rolls_back_selected_scope_and_individual_retry_keeps_first_unit(): void
    {
        $a = $this->agreed(meetings: [[2, '09:00'], [4, '09:00']], grouping: 'separate');
        $this->reserve($this->agreed($this->participant(), meetings: [[4, '09:00']]));
        $this->conflict(fn () => $this->reserve($a, units: [0, 1]));
        $this->assertDatabaseMissing('bookings', ['request_id' => $a->id]);
        $first = $this->reserve($a);
        $before = $this->activeClaims();
        $this->conflict(fn () => $this->reserve($a, units: [1]));
        self::assertSame($before, $this->activeClaims());
        self::assertSame('reserved', $this->booking($first)->status);
        $this->assertDatabaseCount('booking_sessions', 2);
    }

    public function test_a_wait_crossing_the_hold_deadline_rolls_back_all_new_claims(): void
    {
        $request = $this->agreed();
        $future = now()->addHours(2);
        DB::listen(function (QueryExecuted $query) use ($future) {
            if (str_contains($query->sql, 'INSERT INTO participant_claims')) {
                $this->travelTo($future);
            }
        });
        try {
            $this->reserve($request);
            self::fail('An expired attempt cannot be acquired.');
        } catch (DomainException $error) {
            self::assertSame('bkStale', $error->getMessage());
        }
        $this->assertDatabaseCount('participant_claims', 0);
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('reservation_commands', 0);
    }

    public function test_a_confirmed_lesson_cannot_be_released_by_a_direct_expiry_or_duration_rewrite(): void
    {
        $id = $this->reserve($this->agreed());
        $attempt = $this->attempt($id);
        app(SimulateCollection::class)->execute($attempt->id, 'on-time');
        $this->sqlFailure(fn () => DB::table('reservation_attempts')->where('id', $attempt->id)->update(['status' => 'expired']), 'P0001');
        $this->sqlFailure(fn () => DB::table('booking_sessions')->where('booking_id', $attempt->booking_id)
            ->update(['version' => 2, 'ends_at' => DB::raw("ends_at + interval '5 minutes'")]), 'P0001');
        self::assertCount(2, $this->activeClaims());
    }

    public function test_interrupted_reservation_writes_retry_safely_even_when_the_response_is_lost(): void
    {
        $r = $this->agreed();
        $operation = (string) Str::uuid();
        $reserve = fn () => $this->reserve($r, $operation);
        $jobs = DB::table('jobs')->count();
        foreach (['bookings', 'booking_sessions', 'participant_claims', 'jobs'] as $table) {
            $this->interrupt($table, 'insert', $reserve);
            foreach (['bookings', 'booking_sessions', 'participant_claims', 'reservation_attempts'] as $empty) {
                $this->assertDatabaseCount($empty, 0);
            }
            $this->assertDatabaseCount('jobs', $jobs);
        }
        $id = $reserve();
        self::assertSame($id, $reserve());
        $this->assertDatabaseCount('jobs', $jobs + 2);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('reservation_attempts', 1);
        $this->assertDatabaseCount('participant_claims', 2);
    }

    public function test_interruption_during_swap_cancellation_or_expiration_preserves_time_until_commit(): void
    {
        $id = $this->reserve($this->agreed());
        $change = $this->propose($id);
        $before = $this->activeClaims();
        $jobs = DB::table('jobs')->count();
        $this->interrupt('participant_claims', 'insert', fn () => $this->answer($id, $change));
        $this->assertDatabaseHas('schedule_changes', ['public_id' => $change, 'status' => 'pending']);
        $this->interrupt('jobs', 'insert', fn () => app(CancelBooking::class)->execute($this->customer, $id, 2, 'Availability changed.'));
        $this->assertDatabaseCount('booking_cancellations', 0);
        $attempt = $this->attempt($id);
        $this->travelTo(CarbonImmutable::parse($attempt->expires_at));
        $expire = fn () => app(ExpireReservation::class)->execute($attempt->id);
        $this->interrupt('jobs', 'insert', $expire);
        self::assertSame($before, $this->activeClaims());
        self::assertSame('reserved', $this->booking($id)->status);
        $this->assertDatabaseCount('jobs', $jobs);
        self::assertTrue($expire());
        self::assertFalse($expire());
        self::assertSame([], $this->activeClaims());
        $this->assertDatabaseCount('jobs', $jobs + 2);
    }

    public function test_queue_retry_delivers_once_and_obsolete_deliveries_stay_private(): void
    {
        $r = $this->agreed();
        Queue::fake([DeliverNotification::class]);
        $id = $this->reserve($r);
        $jobs = Queue::pushed(DeliverNotification::class);
        self::assertCount(2, $jobs);
        $jobs[0]->handle();
        $jobs[0]->handle();
        app(CancelBooking::class)->execute($this->customer, $id, 1, 'Changed plans.');
        $jobs[1]->handle();
        self::assertSame(1, DB::table('notifications')->where('type', 'like', 'booking.%')->count());
    }

    private function interrupt(string $table, string $operation, Closure $work): void
    {
        DB::unprepared("CREATE OR REPLACE FUNCTION pg_temp.fail_write() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'Injected failure'; END $$;
            CREATE TRIGGER interrupt_test AFTER $operation ON $table FOR EACH ROW EXECUTE FUNCTION pg_temp.fail_write()");
        try {
            $this->sqlFailure($work, 'P0001', injected: true);
        } finally {
            DB::statement("DROP TRIGGER interrupt_test ON $table");
        }
    }

    private function sqlFailure(Closure $operation, string $state, bool $injected = false): void
    {
        try {
            DB::transaction($operation);
            self::fail("Expected SQLSTATE $state.");
        } catch (QueryException $error) {
            self::assertSame($state, $error->getCode());
            if ($injected) {
                self::assertStringContainsString('Injected failure', $error->getMessage());
            }
        }
    }
}
