<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Actions\Bookings\CancelBooking;
use App\Actions\Bookings\ExpireReservation;
use App\Actions\Bookings\SimulateCollection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class BookingStateConcurrencyTest extends TestCase
{
    use BookingRaces;

    #[DataProvider('orders')]
    public function test_expiry_versus_simulated_verified_collection(bool $collectionFirst): void
    {
        $id = $this->reserve($this->agreed());
        $attempt = $this->attempt($id);
        $deadline = CarbonImmutable::parse($attempt->expires_at);
        $collect = fn () => app(SimulateCollection::class)->execute($attempt->id, 'synthetic-receipt');
        $expire = fn () => CarbonImmutable::withTestNow($deadline, fn () => app(ExpireReservation::class)->execute($attempt->id));
        $this->race($collectionFirst ? $collect : $expire, $collectionFirst ? $expire : $collect);
        self::assertSame($collectionFirst ? 'confirmed' : 'expired', $this->booking($id)->status);
        self::assertSame($collectionFirst ? 'confirmed' : 'review', DB::table('collection_simulations')->sole()->outcome);
        self::assertCount($collectionFirst ? 2 : 0, $this->activeClaims());
        if (! $collectionFirst) {
            $this->reserve($this->agreed($this->participant()));
            self::assertCount(2, $this->activeClaims());
        }
    }

    #[DataProvider('orders')]
    public function test_cancellation_versus_expiry_releases_once(bool $cancelFirst): void
    {
        $id = $this->reserve($this->agreed());
        $attempt = $this->attempt($id);
        $deadline = CarbonImmutable::parse($attempt->expires_at);
        $jobs = DB::table('jobs')->count();
        $cancel = fn () => app(CancelBooking::class)->execute($this->customer, $id, 1, 'Change of plan.');
        $expire = fn () => CarbonImmutable::withTestNow($deadline, fn () => app(ExpireReservation::class)->execute($attempt->id));
        $this->race($cancelFirst ? $cancel : $expire, $cancelFirst ? $expire : $cancel, $cancelFirst ? 'ok' : 'bkStale');
        self::assertSame($cancelFirst ? 'cancelled' : 'expired', $this->booking($id)->status);
        self::assertSame([], $this->activeClaims());
        $this->assertDatabaseCount('booking_cancellations', $cancelFirst ? 1 : 0);
        $this->assertDatabaseCount('jobs', $jobs + 2);
    }

    public function test_competing_expiry_workers_and_a_renewal_against_late_collection(): void
    {
        $r = $this->agreed();
        $id = $this->reserve($r);
        $attempt = $this->attempt($id);
        $this->travelTo(CarbonImmutable::parse($attempt->expires_at));
        $expire = fn () => app(ExpireReservation::class)->due();
        $jobs = DB::table('jobs')->count();
        $this->race($expire, $expire);
        $this->assertDatabaseCount('jobs', $jobs + 2);
        self::assertSame('expired', $this->booking($id)->status);
        $renew = fn () => $this->reserve($r, renewals: [0 => $attempt->public_id]);
        $late = fn () => app(SimulateCollection::class)->execute($attempt->id, 'synthetic-late');
        $this->race($renew, $late);
        self::assertSame('review', DB::table('collection_simulations')->sole()->outcome);
        self::assertSame('reserved', $this->booking($id)->status);
        $this->assertDatabaseCount('reservation_attempts', 2);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('jobs', $jobs + 4);
        self::assertCount(2, $this->activeClaims());
        self::assertNotSame($attempt->id, $this->attempt($id)->id);
    }

    #[DataProvider('orders')]
    public function test_competing_wednesday_reservation_and_tuesday_schedule_swap(bool $swapFirst): void
    {
        $id = $this->reserve($this->agreed());
        $proposal = $this->propose($id);
        $competitor = $this->agreed($this->participant(), meetings: [[3, '14:00']]);
        $swap = fn () => $this->answer($id, $proposal);
        $hold = fn () => $this->reserve($competitor);
        $this->race($swapFirst ? $swap : $hold, $swapFirst ? $hold : $swap, 'bkConflict');
        $this->assertDatabaseCount('bookings', $swapFirst ? 1 : 2);
        self::assertCount($swapFirst ? 2 : 4, $this->activeClaims());
        $this->assertDatabaseHas('schedule_changes', ['status' => $swapFirst ? 'accepted' : 'conflict']);
        $session = DB::table('booking_sessions')->where('booking_id', $this->booking($id)->id)->sole();
        self::assertTrue(CarbonImmutable::parse($session->starts_at)->eq(
            $swapFirst ? $this->monday->addDays(2)->setTime(14, 0) : $this->monday->addDay()->setTime(9, 0)));
    }

    #[DataProvider('orders')]
    public function test_two_parties_cannot_publish_different_times_from_the_same_schedule_revision(bool $customerFirst): void
    {
        $id = $this->reserve($this->agreed());
        $customer = fn () => $this->propose($id, '10:00', actor: $this->customer);
        $tutor = fn () => $this->propose($id);
        $this->race($customerFirst ? $customer : $tutor, $customerFirst ? $tutor : $customer, 'bkStale');
        $proposal = DB::table('schedule_changes')->sole();
        self::assertSame($customerFirst ? $this->customer->id : $this->tutor->id, $proposal->proposer_id);
        self::assertSame('pending', $proposal->status);
        $this->assertDatabaseCount('participant_claims', 2);
    }

    public static function decisions(): iterable
    {
        foreach (['accept', 'withdraw', 'cancel'] as $response) {
            yield $response.' after acceptance' => [$response, true];
            if ($response !== 'accept') {
                yield $response.' before acceptance' => [$response, false];
            }
        }
    }

    #[DataProvider('decisions')]
    public function test_accepting_a_move_against_duplicate_acceptance_withdrawal_or_cancellation(string $decision, bool $acceptFirst): void
    {
        $id = $this->reserve($this->agreed());
        $proposal = $this->propose($id);
        $accept = fn () => $this->answer($id, $proposal);
        $other = $decision === 'cancel'
            ? fn () => app(CancelBooking::class)->execute($this->customer, $id, 2, 'Class conflict.')
            : fn () => $this->answer($id, $proposal, $decision);
        $jobs = DB::table('jobs')->count();
        $this->race($acceptFirst ? $accept : $other, $acceptFirst ? $other : $accept, 'bkStale');
        $cancelled = ! $acceptFirst && $decision === 'cancel';
        $this->assertDatabaseCount('jobs', $jobs + 2);
        self::assertSame($acceptFirst ? 'accepted' : ($cancelled ? 'cancelled' : 'withdrawn'), DB::table('schedule_changes')->sole()->status);
        self::assertSame($cancelled ? 'cancelled' : 'reserved', $this->booking($id)->status);
        self::assertCount($cancelled ? 0 : 2, $this->activeClaims());
    }
}
