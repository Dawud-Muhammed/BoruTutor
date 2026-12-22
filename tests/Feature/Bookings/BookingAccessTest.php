<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Actions\Agreements\RespondToAgreement;
use App\Actions\Family\ChangeGuardianLink;
use App\Models\User;
use Database\Factories\BookingPlanFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BookingAccessTest extends TestCase
{
    use BookingScenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setupWeek();
        $this->withoutVite();
    }

    private function command(): array
    {
        return ['operationId' => (string) Str::uuid(), 'units' => [0], 'revision' => 1, 'confirmed' => true];
    }

    public function test_only_the_authorized_customer_can_reserve_the_current_signed_scope(): void
    {
        $request = $this->hired();
        $url = '/bookings/reserve/'.$request->public_id;
        $body = $this->command();
        $this->acting($this->customer)->postJson($url, $body)->assertConflict();
        $this->submit($request, BookingPlanFactory::make($this->monday, [[2, '09:00']]));
        $this->sign($this->customer, $request);
        $this->postJson($url, $body)->assertConflict();
        $this->sign($this->tutor, $request);
        $this->acting($this->tutor)->postJson($url, $body)->assertForbidden();
        $this->acting($this->customer)->postJson($url.'/read')->assertOk()->assertJsonPath('units.0.available', true)
            ->assertJsonPath('units.0.total', 40000)->assertDontSee('destination')->assertDontSee('private_support');
        foreach ([['units' => [1]], ['units' => [0, 0]], ['units' => ['0']], ['confirmed' => false], ['tutor' => 1],
            ['status' => 'confirmed'], ['total' => 0], ['participants' => []], ['voluntary' => true]] as $forged) {
            $this->postJson($url, $forged + $body)->assertUnprocessable();
        }
        $this->assertDatabaseCount('bookings', 0);
        $this->commission(1);
        $id = $this->postJson($url, $body)->assertOk()->json('bookings.0');
        $this->postJson($url, $body)->assertJsonPath('bookings.0', $id);
        $this->assertDatabaseCount('reservation_attempts', 1);
        $this->assertDatabaseHas('agreement_revisions', ['request_id' => $request->id, 'policy' => 1]);
        $this->assertCount(2, $this->activeClaims());
        $this->assertSame(40000, $this->postJson("/bookings/$id/read")->json('total'));
    }

    public function test_existing_appointments_survive_an_unlisted_profile_but_not_a_suspended_account(): void
    {
        $id = $this->reserve($this->agreed());
        DB::table('member_profiles')->where('user_id', $this->tutor->id)->update(['published' => false]);
        $url = "/bookings/$id/read";
        $this->acting($this->customer)->postJson($url)->assertOk()->assertJsonPath('status', 'reserved');
        User::whereKey($this->tutor->id)->update(['suspended_at' => now()]);
        $this->postJson($url)->assertNotFound();
        self::assertCount(2, $this->activeClaims());
    }

    public function test_a_move_onto_an_unreserved_unit_removes_its_preview_availability(): void
    {
        $r = $this->agreed(meetings: [[2, '09:00'], [3, '14:00']], grouping: 'separate');
        $id = $this->reserve($r);
        $this->answer($id, $this->propose($id));
        $this->acting($this->customer)->postJson('/bookings/reserve/'.$r->public_id.'/read')
            ->assertOk()->assertJsonPath('units.1.available', false);
        $this->conflict(fn () => $this->reserve($r, units: [1]));
        self::assertCount(2, $this->activeClaims());
    }

    public function test_a_retry_cannot_change_the_original_selection(): void
    {
        $r = $this->agreed(meetings: [[2, '09:00'], [3, '14:00']], grouping: 'separate');
        $url = '/bookings/reserve/'.$r->public_id;
        $body = $this->command();
        $id = $this->acting($this->customer)->postJson($url, $body)->assertOk()->json('bookings.0');
        $this->postJson($url, ['units' => [0, 1]] + $body)->assertUnprocessable()->assertJsonPath('errors.form', 'bkStale');
        $this->postJson($url, $body)->assertJsonPath('bookings.0', $id);
        $this->assertDatabaseCount('reservation_commands', 1);
        $this->assertDatabaseCount('reservation_attempts', 1);
    }

    public function test_expiry_configuration_availability_and_destination_are_rechecked(): void
    {
        $r = $this->agreed();
        $url = '/bookings/reserve/'.$r->public_id;
        $body = $this->command();
        config(['scheduling.hold_minutes' => null]);
        $this->acting($this->customer)->postJson($url, $body)->assertUnprocessable()->assertJsonPath('errors.form', 'bkPolicy');
        config(['scheduling.hold_minutes' => 30]);
        DB::table('tutor_availability')->where('user_id', $this->tutor->id)->where('day', 2)->update(['starts' => 570]);
        $this->postJson($url.'/read')->assertJsonPath('units.0.available', false);
        $this->postJson($url, $body)->assertUnprocessable()->assertJsonPath('errors.form', 'bkUnavailable');
        $this->destination(1, '0700000023');
        $this->postJson($url, $body)->assertUnprocessable()->assertJsonPath('errors.form', 'bkReview');
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('agreement_finalizations', 1);
    }

    public function test_withdrawn_support_cannot_be_replayed_to_reserve(): void
    {
        $r = $this->hired();
        $actions = app(RespondToAgreement::class);
        $actions->execute($this->customer, $r, ['operation' => 'share', 'confirmed' => true, 'revision' => 0, 'consent' => 0, 'arrangements' => ['reading']]);
        $consent = DB::table('agreement_consents')->sole()->id;
        $this->submit($r, ['consent' => $consent] + BookingPlanFactory::make($this->monday, [[2, '09:00']]));
        $this->sign($this->customer, $r);
        $this->sign($this->tutor, $r);
        $actions->execute($this->customer, $r, ['operation' => 'revoke', 'revision' => 1, 'consent' => $consent]);
        $this->acting($this->customer)->postJson('/bookings/reserve/'.$r->public_id, $this->command())
            ->assertUnprocessable()->assertJsonPath('errors.form', 'bkReview')->assertDontSee('reading');
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_booking_routes_protect_calendar_and_history_from_other_accounts_and_revoked_payers(): void
    {
        $payer = $this->participant('Almaz');
        $link = $this->link($payer, $this->customer);
        $r = $this->agreed(request: $this->opportunity($payer, ['kind' => 'linked', 'source' => $link]));
        $id = $this->reserve($r);
        $url = "/bookings/$id";
        $list = ['from' => $this->monday->toDateString(), 'to' => $this->monday->addWeek()->toDateString()];
        $this->acting($payer)->postJson('/bookings/read', $list)->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.role', 'payer')->assertJsonMissingPath('items.0.total');
        $this->postJson("$url/read")->assertJsonPath('canManage', false)->assertJsonMissingPath('changes');
        $this->postJson($url, ['operation' => 'cancel', 'version' => 1, 'confirmed' => true, 'reason' => 'Change of plans'])->assertNotFound();
        $this->acting($this->customer)->postJson("$url/read")->assertJsonPath('role', 'customer');
        $this->withHeader('X-Profile-Scope', (string) $payer->id)->postJson("$url/read")->assertForbidden();
        $outsider = $this->participant('Another member');
        $this->acting($outsider)->postJson('/bookings/read', $list)->assertJsonCount(0, 'items');
        $this->get($url)->assertNotFound();
        $this->postJson("$url/read")->assertNotFound();
        foreach ([$this->owner, User::where('category', 'staff')->firstOrFail()] as $privileged) {
            $this->acting($privileged)->postJson("$url/read")->assertForbidden();
            $this->get('/bookings')->assertForbidden();
        }
        app(ChangeGuardianLink::class)->execute($payer, $link, 'revoke');
        foreach ([$payer, $this->customer, $this->tutor] as $actor) {
            $this->acting($actor)->postJson('/bookings/read', $list)->assertJsonCount(0, 'items');
            $this->postJson("$url/read")->assertNotFound();
        }
        self::assertCount(2, $this->activeClaims());
    }

    public function test_agenda_is_bounded_and_detail_mutations_reject_stale_and_malformed_fields(): void
    {
        $id = $this->reserve($this->agreed());
        $url = "/bookings/$id";
        $day = $this->monday->addDay()->toDateString();
        $this->acting($this->customer)->postJson('/bookings/read', ['from' => $day, 'to' => $day])->assertOk()
            ->assertJsonPath('items.0.startsAt', $day.'T06:00:00.000000Z')->assertJsonPath('items.0.publicId', $id);
        foreach (['2025-02-29', $this->monday->addDays(95)->toDateString(), $this->monday->toDateString()] as $invalid) {
            $this->postJson('/bookings/read', ['from' => $day, 'to' => $invalid])->assertUnprocessable();
        }
        $data = ['version' => 1, 'operation' => 'propose', 'session' => 0, 'date' => $day, 'time' => '11:00'];
        foreach ([['date' => '2025-02-29'], ['date' => '2100-01-01'], ['time' => '24:00'], ['time' => '9:15'],
            ['version' => 2], ['duration' => 5], ['reason' => '<script>'], ['operation' => 'cancel']] as $invalid) {
            $this->postJson($url, $invalid + $data)->assertUnprocessable();
        }
        $this->postJson($url, $data)->assertOk();
        $change = DB::table('schedule_changes')->sole()->public_id;
        $answer = ['operation' => 'accept', 'version' => 2, 'change' => $change];
        $this->postJson($url, $answer)->assertForbidden();
        $this->acting($this->tutor)->postJson($url, $answer)->assertOk();
        $this->postJson($url, $answer)->assertUnprocessable();
        $this->assertDatabaseCount('schedule_changes', 1);
        $this->assertDatabaseCount('participant_claims', 4);
        self::assertCount(2, $this->activeClaims());
    }
}
