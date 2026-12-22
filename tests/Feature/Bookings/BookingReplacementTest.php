<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Actions\Bookings\CancelBooking;
use App\Actions\Bookings\SimulateCollection;
use Database\Factories\BookingPlanFactory;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BookingReplacementTest extends TestCase
{
    use BookingScenarios, RefreshDatabase;

    public function test_a_failed_replacement_can_be_retried_after_the_competing_customer_releases_the_slot(): void
    {
        $this->setupWeek();
        $r = $this->agreed();
        $original = $this->reserve($r);
        $other = $this->participant('Ruth');
        $competitor = $this->reserve($this->agreed($other, meetings: [[4, '11:00']]));
        $this->submit($r, ['revision' => 1, 'active' => 1] + BookingPlanFactory::make($this->monday, [[4, '11:00']]));
        $this->sign($this->tutor, $r, 2);
        $this->sign($this->customer, $r, 2);
        self::assertSame('review', app(SimulateCollection::class)->execute($this->attempt($original)->id, 'after-replacement'));
        $claims = $this->activeClaims();
        $jobs = DB::table('jobs')->count();
        $this->conflict(fn () => $this->reserve($r, revision: 2));
        self::assertSame($claims, $this->activeClaims());
        self::assertSame('reserved', $this->booking($original)->status);
        $this->assertDatabaseCount('jobs', $jobs);
        $this->assertDatabaseCount('bookings', 2);
        app(CancelBooking::class)->execute($other, $competitor, 1, 'Another class arranged.');
        $new = $this->reserve($r, revision: 2);
        self::assertNotSame($original, $new);
        self::assertSame('replaced', $this->booking($original)->status);
        self::assertSame('reserved', $this->booking($new)->status);
        $newId = $this->booking($new)->id;
        self::assertSame([$newId, $newId], array_column($this->activeClaims(), 'booking_id'));
        self::assertSame($new, $this->reserve($r, revision: 2));
        self::assertSame(2, DB::table('agreement_finalizations')->where('request_id', $r->id)->count());
        $this->assertDatabaseCount('bookings', 3);
    }

    public function test_a_replacement_cannot_automatically_divide_one_active_obligation_into_two(): void
    {
        $this->setupWeek();
        $r = $this->agreed(meetings: [[2, '09:00'], [4, '11:00']]);
        $original = $this->reserve($r);
        $before = $this->activeClaims();
        $replacement = BookingPlanFactory::make($this->monday, [[2, '15:00'], [4, '17:00']], grouping: 'separate');
        $this->submit($r, ['revision' => 1, 'active' => 1] + $replacement);
        $this->sign($this->tutor, $r, 2);
        $this->sign($this->customer, $r, 2);
        try {
            $this->reserve($r, units: [0, 1], revision: 2);
            self::fail('Re-grouping an active booking requires review.');
        } catch (DomainException $failure) {
            self::assertSame('bkReview', $failure->getMessage());
        }
        self::assertSame($before, $this->activeClaims());
        self::assertSame('reserved', $this->booking($original)->status);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('reservation_attempts', 1);
        $this->assertDatabaseCount('booking_sessions', 2);
    }
}
