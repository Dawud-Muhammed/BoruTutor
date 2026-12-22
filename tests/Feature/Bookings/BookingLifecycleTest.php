<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Actions\Bookings\CancelBooking;
use App\Actions\Bookings\ExpireReservation;
use App\Actions\Bookings\SimulateCollection;
use App\Services\Access\AccessAudit;
use Carbon\CarbonImmutable;
use Database\Factories\BookingPlanFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BookingLifecycleTest extends TestCase
{
    use BookingScenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setupWeek();
    }

    public function test_f04_after_deadline_another_learner_keeps_the_slot_and_a_late_credit_only_creates_review_evidence(): void
    {
        $other = $this->agreed($this->participant('Ruth'));
        $id = $this->reserve($this->agreed());
        $attempt = $this->attempt($id);
        $deadline = CarbonImmutable::parse($attempt->expires_at);
        config(['scheduling.hold_minutes' => 120]);
        $this->travelTo($deadline->subSecond());
        $this->artisan('bookings:expire')->expectsOutputToContain('Expired reservations: 0')->assertSuccessful();
        self::assertCount(2, $this->activeClaims());
        $this->travelTo($deadline);
        $this->artisan('bookings:expire')->expectsOutputToContain('Expired reservations: 1')->assertSuccessful();
        $this->artisan('bookings:expire')->expectsOutputToContain('Expired reservations: 0')->assertSuccessful();
        self::assertSame([], $this->activeClaims());
        $replacement = $this->reserve($other);
        $claims = $this->activeClaims();
        $jobs = DB::table('jobs')->count();
        $simulate = app(SimulateCollection::class);
        foreach (['synthetic-a', 'synthetic-a', 'synthetic-b'] as $credit) {
            self::assertSame('review', $simulate->execute($attempt->id, $credit));
        }
        self::assertCount(2, $claims);
        self::assertSame($claims, $this->activeClaims());
        self::assertSame('reserved', $this->booking($replacement)->status);
        self::assertSame('expired', $this->booking($id)->status);
        $this->assertDatabaseCount('collection_simulations', 2);
        $this->assertDatabaseHas('collection_simulations', ['credit' => 'synthetic-a', 'attempt_id' => $attempt->id, 'outcome' => 'review']);
        $this->assertDatabaseCount('bookings', 2);
        $this->assertDatabaseCount('jobs', $jobs);
    }

    public function test_slow_scheduler_does_not_block_another_customer_from_acquiring_an_expired_hold(): void
    {
        $id = $this->reserve($this->agreed());
        $r = $this->agreed($this->participant('Ruth'));
        $this->travelTo(CarbonImmutable::parse($this->attempt($id)->expires_at)->addMinute());
        $new = $this->reserve($r);
        self::assertSame('expired', $this->booking($id)->status);
        self::assertSame('reserved', $this->booking($new)->status);
        self::assertEqualsCanonicalizing([$r->customer_id, $this->tutor->id], array_column($this->activeClaims(), 'participant_id'));
        self::assertSame(0, app(ExpireReservation::class)->due());
    }

    public function test_old_credit_cannot_confirm_a_new_attempt_for_the_same_agreement(): void
    {
        $r = $this->agreed();
        $id = $this->reserve($r);
        $old = $this->attempt($id);
        $this->travelTo(CarbonImmutable::parse($old->expires_at));
        self::assertTrue(app(ExpireReservation::class)->execute($old->id));
        self::assertSame($id, $this->reserve($r, renewals: [0 => $old->public_id]));
        $renewal = $this->attempt($id);
        self::assertNotSame($renewal->public_id, $old->public_id);
        self::assertSame('review', app(SimulateCollection::class)->execute($old->id, 'late'));
        self::assertSame('reserved', $this->attempt($id)->status);
        self::assertSame([$renewal->id, $renewal->id], array_column($this->activeClaims(), 'attempt_id'));
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('booking_sessions', 1);
        $this->assertDatabaseCount('reservation_attempts', 2);
    }

    public function test_competing_wednesday_booking_cannot_displace_tuesday_and_an_overlap_with_own_claim_can_move(): void
    {
        $id = $this->reserve($this->agreed());
        $change = $this->propose($id);
        $this->reserve($this->agreed($this->participant('Ruth'), meetings: [[3, '14:00']]));
        $before = $this->activeClaims();
        $this->conflict(fn () => $this->answer($id, $change));
        self::assertSame($before, $this->activeClaims());
        $this->assertDatabaseCount('bookings', 2);
        $this->assertDatabaseHas('schedule_changes', ['public_id' => $change, 'status' => 'conflict']);
        $this->assertDatabaseMissing('access_events', ['action' => 'booking.accepted']);
        $partial = $this->propose($id, '09:30', 2, $this->booking($id)->version);
        $this->answer($id, $partial, version: $this->booking($id)->version);
        self::assertCount(4, $this->activeClaims());
        self::assertSame(2, DB::table('participant_claims')->whereNotNull('released_at')->count());
        $session = DB::table('booking_sessions')->where('booking_id', $this->booking($id)->id)->sole();
        self::assertTrue(CarbonImmutable::parse($session->starts_at)->eq($this->monday->addDay()->setTime(9, 30)));
        self::assertSame('09:00', DB::table('agreement_revisions')->where('request_id', $this->booking($id)->request_id)->value('terms->lessons->0->time'));
    }

    public function test_part_of_a_week_or_a_funded_cancellation_goes_to_review_without_moving_the_charge(): void
    {
        $week = $this->agreed(meetings: [[2, '09:00'], [4, '11:00']]);
        $id = $this->reserve($week);
        $original = DB::table('agreement_revisions')->sole()->quote;
        $before = $this->activeClaims();
        $cancel = app(CancelBooking::class);
        $cancel->execute($this->customer, $id, 1, 'Class conflict.', 0);
        self::assertSame('review', $this->booking($id)->status);
        self::assertSame($before, $this->activeClaims());
        self::assertSame($original, DB::table('agreement_revisions')->sole()->quote);
        $quote = json_decode($original, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([[30000, 50000], 80000, 4000, 76000], [$quote['allocations'], $quote['total'], $quote['commission'], $quote['net']]);
        $paid = $this->reserve($this->agreed(meetings: [[3, '10:00']]));
        self::assertSame('confirmed', app(SimulateCollection::class)->execute($this->attempt($paid)->id, 'fictional-confirmation'));
        $before = $this->activeClaims();
        $cancel->execute($this->tutor, $paid, $this->booking($paid)->version, 'Changed availability.');
        self::assertSame('review', $this->booking($paid)->status);
        self::assertSame($before, $this->activeClaims());
        self::assertSame(2, DB::table('booking_cancellations')->where('review', true)->count());
        $this->travelTo(now()->addHours(2));
        self::assertSame(1, app(ExpireReservation::class)->due());
        self::assertSame('expired', $this->booking($id)->status);
        self::assertSame('review', $this->booking($paid)->status);
        self::assertSame([$this->attempt($paid)->id], array_values(array_unique(array_column($this->activeClaims(), 'attempt_id'))));
    }

    public function test_expiry_never_releases_a_free_lesson_and_cancellation_has_no_financial_effect(): void
    {
        $r = $this->hired();
        app(AccessAudit::class)->record($this->owner, 'demo.voluntary', 'marketplace', $r->id);
        $this->submit($r, BookingPlanFactory::make($this->monday, [[2, '09:00']], free: true));
        $this->sign($this->customer, $r);
        $this->sign($this->tutor, $r);
        $id = $this->reserve($r);
        self::assertSame('voluntary', $this->booking($id)->status);
        self::assertNull($this->attempt($id)->expires_at);
        self::assertFalse(app(ExpireReservation::class)->execute($this->attempt($id)->id));
        app(CancelBooking::class)->execute($this->customer, $id, 1, 'Assessment scheduled.');
        self::assertSame('cancelled', $this->booking($id)->status);
        self::assertSame([], $this->activeClaims());
        $this->assertDatabaseCount('collection_simulations', 0);
    }
}
