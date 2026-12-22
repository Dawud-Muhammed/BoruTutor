<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Groups\ChangeGroupMembership;
use App\Models\User;
use Database\Factories\BookingPlanFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ReservationConcurrencyTest extends TestCase
{
    use BookingRaces;

    public static function conflicts(): iterable
    {
        foreach (['tutor', 'learner', 'cross-role', 'groups'] as $collision) {
            foreach (self::orders() as $label => [$first]) {
                yield "$collision $label" => [$collision, $first];
            }
        }
    }

    #[DataProvider('conflicts')]
    public function test_a_shared_member_excludes_the_competing_reservation_even_in_different_roles(string $collision, bool $first): void
    {
        $other = $this->additionalTutor();
        $learner = $this->participant('Ruth', 'basic');
        if ($collision === 'groups') {
            $a = $this->participant('Sami', 'basic');
            $b = $this->participant('Liya', 'basic');
            $one = $this->agreed($a, request: $this->forTeam($this->team($a, $learner)));
            $two = $this->agreed($b, $other, request: $this->forTeam($this->team($b, $learner)));
        } else {
            $one = $this->agreed();
            $two = match ($collision) {
                'learner' => $this->agreed(tutor: $other),
                'cross-role' => $this->agreed($this->tutor, $other),
                default => $this->agreed($learner),
            };
        }
        [$winner,$loser] = $first ? [$one, $two] : [$two, $one];
        $jobs = DB::table('jobs')->count();
        $this->race(fn () => $this->reserve($winner), fn () => $this->reserve($loser), 'bkConflict');
        self::assertSame($winner->id, DB::table('bookings')->sole()->request_id);
        $this->assertDatabaseCount('reservation_attempts', 1);
        $this->assertDatabaseCount('booking_sessions', 1);
        $count = $collision === 'groups' ? 3 : 2;
        $this->assertDatabaseCount('participant_claims', $count);
        self::assertCount($count, $this->activeClaims());
        $this->assertDatabaseCount('jobs', $jobs + $count);
        $this->assertDatabaseCount('collection_simulations', 0);
    }

    public function test_final_learner_claim_becomes_unavailable_while_five_other_claims_are_tentative(): void
    {
        $leader = $this->participant('Sami', 'basic');
        $members = array_map(fn ($name) => $this->participant($name, 'basic'), ['Hana', 'Liya', 'Abel', 'Kebede']);
        $team = $this->team($leader, ...$members);
        $group = $this->agreed($leader, request: $this->forTeam($team));
        $other = $this->agreed($members[3], $this->additionalTutor());
        $jobs = DB::table('jobs')->count();
        $this->race(fn () => $this->reserve($other), fn () => $this->reserve($group), 'bkConflict', function () {
            // Both workers have reached the exclusion constraint. Two successful
            // rows and six group ids exist, but pending group writes remain invisible.
            self::assertSame(8, DB::scalar('select last_value from participant_claims_id_seq'));
            $this->assertDatabaseCount('participant_claims', 2);
        });
        $this->assertDatabaseCount('jobs', $jobs + 2);
        self::assertSame($other->id, DB::table('bookings')->sole()->request_id);
        self::assertSame($other->customer_id, $members[3]->id);
        $this->assertDatabaseCount('booking_sessions', 1);
        $this->assertDatabaseCount('participant_claims', 2);
        $this->assertDatabaseCount('agreement_finalizations', 2);
    }

    public function test_double_click_distinct_operations_and_replays_resolve_the_same_unit(): void
    {
        $r = $this->agreed();
        $jobs = DB::table('jobs')->count();
        $uuid = (string) Str::uuid();
        $a = fn () => $this->reserve($r, $uuid);
        $b = fn () => $this->reserve($r);
        $this->race($a, $a);
        $this->race($a, $b);
        self::assertSame($a(), $b());
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('reservation_attempts', 1);
        $this->assertDatabaseCount('booking_sessions', 1);
        $this->assertDatabaseCount('participant_claims', 2);
        $this->assertDatabaseCount('jobs', $jobs + 2);
    }

    public function test_a_separate_booking_commits_while_the_first_is_open(): void
    {
        $a = $this->agreed();
        $b = $this->agreed($this->participant(), $this->additionalTutor());
        $this->race(fn () => $this->reserve($a), function () use ($a, $b) {
            $this->reserve($b);
            $this->reserve($a);
        }, 'ok', function () use ($b) {
            $this->assertDatabaseHas('bookings', ['request_id' => $b->id, 'status' => 'reserved']);
        });
        $this->assertDatabaseCount('bookings', 2);
        $this->assertDatabaseCount('participant_claims', 4);
    }

    public function test_replacement_wins_over_obsolete_revision_even_with_no_overlap(): void
    {
        $r = $this->agreed();
        $this->submit($r, ['revision' => 1, 'active' => 1] + BookingPlanFactory::make($this->monday, [[4, '11:00']]));
        $this->sign($this->tutor, $r, 2);
        $this->sign($this->customer, $r, 2);
        $this->race(fn () => $this->reserve($r, revision: 2), fn () => $this->reserve($r), '409');
        self::assertSame(2, DB::table('bookings')->sole()->revision);
        $this->assertDatabaseCount('participant_claims', 2);
        $this->assertDatabaseCount('agreement_finalizations', 2);
    }

    #[DataProvider('orders')]
    public function test_tutor_suspension_link_revocation_and_leaving_a_group_serialize_with_holds(bool $first): void
    {
        $guardian = $this->participant('Almaz');
        $link = $this->link($guardian, $this->customer);
        $a = $this->agreed(request: $this->opportunity($guardian, ['kind' => 'linked', 'source' => $link]));
        $b = $this->agreed(meetings: [[2, '11:00']]);
        $leader = $this->participant('Sami', 'basic');
        $member = $this->participant('Kebede', 'basic');
        $group = $this->team($leader, $member);
        $c = $this->agreed($leader, meetings: [[2, '15:00']], request: $this->forTeam($group));
        foreach ([
            [$a, fn () => app(ChangeGuardianLink::class)->execute($guardian, $link, 'revoke')],
            [$c, fn () => app(ChangeGroupMembership::class)->execute($member, $group->id, 'leave', $group->version)],
            [$b, fn () => User::whereKey($this->tutor->id)->update(['suspended_at' => now()])],
        ] as [$request,$change]) {
            $hold = fn () => $this->reserve($request);
            $this->race($first ? $hold : $change, $first ? $change : $hold, $first ? 'ok' : '409');
        }
        $this->assertDatabaseCount('bookings', $first ? 3 : 0);
        $this->assertDatabaseCount('participant_claims', $first ? 7 : 0);
    }
}
