<?php

declare(strict_types=1);

namespace Tests\Feature\Agreements;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Queries\Access\AuditHistory;
use App\Queries\Agreements\CommercialTerms;
use App\Support\MobileNumber;
use Database\Factories\UserFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CommercialTermsTest extends TestCase
{
    use Agreements,RefreshDatabase;

    public function test_b17_breakdown_and_booking_rounding_follow_the_active_policy(): void
    {
        $this->parties();
        $rules = app(CommercialTerms::class);
        $quote = $rules->quote($this->terms(), 1, $this->tutor->id);
        self::assertSame([], $quote['missing']);
        self::assertSame([30000, 50000], $quote['allocations']);
        self::assertSame([['lessons' => [0, 1], 'total' => 80000, 'commission' => 4000, 'net' => 76000]], $quote['units']);
        self::assertSame(80000, $quote['total']);
        self::assertSame(4000, $quote['commission']);
        self::assertSame(76000, $quote['net']);
        self::assertSame($quote['total'], $quote['net'] + $quote['commission']);
        self::assertSame(500, $quote['policy']['rateBps']);
        self::assertSame('booking_total', $quote['policy']['basis']);
        self::assertSame('mpesa_c2b_b2c', $quote['policy']['payment_route']);
        self::assertSame('tutor', $quote['policy']['recipient']);

        $separate = $rules->quote(['grouping' => 'separate'] + $this->terms(), 1, $this->tutor->id);
        self::assertSame([
            ['lessons' => [0], 'total' => 30000, 'commission' => 1500, 'net' => 28500],
            ['lessons' => [1], 'total' => 50000, 'commission' => 2500, 'net' => 47500],
        ], $separate['units']);
        $small = $this->terms();
        $small['amount'] = '0.20';
        $small['lessons'][0]['allocation'] = $small['lessons'][1]['allocation'] = '0.10';
        self::assertSame(1, $rules->quote($small, 1, $this->tutor->id)['commission']);
        $split = $rules->quote(['grouping' => 'separate'] + $small, 1, $this->tutor->id);
        self::assertSame(2, $split['commission']);
        self::assertSame(18, $split['net']);
        self::assertSame(18, array_sum(array_column($split['units'], 'net')));
    }

    public function test_monthly_agreement_fixes_five_irregular_meetings_and_exact_separate_units(): void
    {
        $this->parties();
        $request = $this->hired();
        $start = now('Africa/Addis_Ababa')->addYear()->startOfYear();
        $lessons = [];
        $amounts = [0 => '87.11', 6 => '99.11', 13 => '100.11', 21 => '101.11', 30 => '112.56'];
        foreach ($amounts as $offset => $allocation) {
            $lessons[] = [
                'date' => $start->copy()->addDays($offset)->toDateString(), 'time' => '14:00',
                'minutes' => 45 + $offset, 'allocation' => $allocation,
            ];
        }
        $terms = [
            'unit' => 'month', 'amount' => '500', 'frequency' => 1, 'lessons' => $lessons,
            'start' => $start->toDateString(), 'end' => $start->copy()->endOfMonth()->toDateString(),
        ];
        $combined = app(CommercialTerms::class)->quote($terms + $this->terms(), 1, $this->tutor->id);
        self::assertSame(2500, $combined['commission']);
        $this->submit($request, ['grouping' => 'separate'] + $terms);
        $this->sign($this->customer, $request);
        $this->sign($this->tutor, $request);
        $accepted = $this->desk($request)['history'][0];
        self::assertSame('accepted', $accepted['status']);
        $quote = $accepted['quote'];
        self::assertSame([8711, 9911, 10011, 10111, 11256], $quote['allocations']);
        self::assertSame($quote['allocations'], array_column($quote['units'], 'total'));
        self::assertSame([[0], [1], [2], [3], [4]], array_column($quote['units'], 'lessons'));
        self::assertSame([436, 496, 501, 506, 563], array_column($quote['units'], 'commission'));
        self::assertSame([50000, 2502, 47498], [$quote['total'], $quote['commission'], $quote['net']]);
        self::assertSame(array_column($lessons, 'date'), array_column($accepted['terms']['lessons'], 'date'));
    }

    public function test_partial_estimates_explain_missing_configuration_and_approved_free_lessons_need_no_wallet(): void
    {
        $this->parties(false);
        $rules = app(CommercialTerms::class);
        $missing = $rules->quote($this->terms(), 1, $this->tutor->id);
        self::assertSame(['comNoPolicy', 'comNoDestination', 'comNoConditions'], $missing['missing']);
        self::assertNull($missing['commission']);
        self::assertNull($missing['net']);
        self::assertNull($missing['destination']);
        $hourly = ['amount' => '400', 'unit' => 'hour', 'frequency' => 1,
            'lessons' => [array_diff_key($this->terms()['lessons'][0], ['allocation' => true])]] + $this->terms();
        $hourlyQuote = $rules->quote($hourly, 1, $this->tutor->id);
        self::assertSame('half_up', $hourlyQuote['hourlyRounding']);
        self::assertSame(60000, $hourlyQuote['total']);

        $this->conditions();
        $freeTerms = $this->terms();
        $freeTerms['amount'] = '0';
        unset($freeTerms['lessons'][0]['allocation'],$freeTerms['lessons'][1]['allocation']);
        $free = $rules->quote($freeTerms, 1, $this->tutor->id, true);
        self::assertSame([], $free['missing']);
        self::assertNull($free['destination']);
        self::assertNull($free['policy']);
        self::assertSame([0, 0], $free['allocations']);
        self::assertSame([], $free['units']);
        self::assertSame([0, 0, 0], [$free['total'], $free['commission'], $free['net']]);
    }

    public function test_only_the_current_professional_can_manage_their_own_destination(): void
    {
        Http::preventStrayRequests();
        $this->parties(false);
        $route = '/tutor/payout';
        $this->getJson($route)->assertUnauthorized();
        foreach ([$this->customer, $this->owner, User::where('category', 'staff')->firstOrFail()] as $actor) {
            $this->acting($actor)->getJson($route)->assertForbidden();
            $this->postJson($route)->assertForbidden();
        }
        $this->acting($this->tutor)->get($route)->assertOk()->assertInertia(fn ($page) => $page->component('tutor/payout')
            ->where('destination', null)->where('version', 0));
        $data = ['phone' => '0700000035', 'operation' => 'register', 'version' => 0, 'current_password' => UserFactory::password()];
        $this->postJson($route, ['current_password' => ''] + $data)->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson($route, ['tutor_id' => $this->customer->id] + $data)->assertUnprocessable()->assertJsonValidationErrors('form');
        $this->postJson($route, ['phone' => '0911111111'] + $data)->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertDatabaseCount('tutor_payout_destinations', 0);
        $this->postJson($route, $data)->assertRedirectToRoute('tutor.payout');
        $this->postJson($route, $data)->assertUnprocessable()->assertJsonValidationErrors('version');

        $stored = DB::table('tutor_payout_destinations')->sole();
        $canonical = MobileNumber::requireCanonical($data['phone']);
        self::assertSame($this->tutor->id, $stored->tutor_id);
        self::assertSame($canonical, Crypt::decryptString($stored->encrypted_phone));
        $response = $this->get($route, ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])
            ->assertOk()->assertJsonPath('encryptHistory', true)
            ->assertJsonPath('props.destination.masked', MobileNumber::mask($canonical))
            ->assertJsonPath('props.history.data.0.id', 1);
        self::assertStringContainsString('no-store', $response->headers->get('cache-control'));
        $audit = DB::table('access_events')->where('action', 'destination.registered')->sole();
        self::assertSame('marketplace', $audit->target);
        foreach ([$data['phone'], $canonical, $stored->encrypted_phone] as $private) {
            self::assertStringNotContainsString($private, $response->getContent());
            self::assertStringNotContainsString($private, json_encode($audit));
        }
        self::assertSame(0, app(AuditHistory::class)->listing($this->owner, 'destination.registered', '')['total']);
        Http::assertNothingSent();
    }

    public function test_registration_changes_preserve_history_and_do_not_fall_back_to_an_older_number(): void
    {
        $this->parties();
        $this->destination(1, '+251 700 000 049');
        $rules = app(CommercialTerms::class);
        self::assertSame(2, $rules->current($this->tutor->id)['destination']['version']);
        $this->acting($this->tutor)->postJson('/tutor/payout', [
            'operation' => 'withdraw', 'version' => 2, 'current_password' => UserFactory::password(),
        ])->assertRedirectToRoute('tutor.payout');
        self::assertSame(['comNoDestination'], $rules->current($this->tutor->id)['missing']);
        $this->get('/tutor/payout')->assertOk()->assertInertia(fn ($page) => $page->where('destination', null)->where('version', 3)
            ->where('history.data.0.masked', null)
            ->where('history.data.1.masked', MobileNumber::mask('+251700000049'))
            ->where('history.data.2.masked', MobileNumber::mask('+251700000021')));
        $this->destination(3, '0700000030');
        self::assertSame(4, $rules->current($this->tutor->id)['destination']['version']);
    }

    public function test_private_credentials_are_not_flashed_or_accepted_from_a_different_tab(): void
    {
        $this->parties(false);
        $data = ['phone' => '0700000044', 'current_password' => 'wrong', 'operation' => 'register', 'version' => 0];
        $this->acting($this->tutor)->from('/tutor/payout')->post('/tutor/payout', $data)
            ->assertSessionHasErrors('current_password')
            ->assertSessionMissing('_old_input.phone')->assertSessionMissing('_old_input.current_password');
        $this->withHeader('X-Profile-Scope', (string) $this->customer->id)->postJson('/tutor/payout', $data)->assertForbidden();
        $this->assertDatabaseCount('tutor_payout_destinations', 0);
    }

    public function test_condition_publication_needs_owner_confirmation_and_exposes_no_free_text_in_audit(): void
    {
        $this->parties(false);
        $route = '/owner/conditions';
        $data = ['terms' => 'Fictional test only. Agree changes and review disputes with the designated approver.', 'version' => 0, 'confirmed' => true];
        $this->acting($this->customer)->postJson($route, $data)->assertForbidden();
        $this->acting($this->owner)->withSession(['auth.password_confirmed_at' => now()->subHour()->timestamp]);
        $this->postJson($route, $data)->assertStatus(423);
        $this->acting($this->owner)->get($route)->assertOk()->assertInertia(fn ($page) => $page->component('owner/conditions')->where('version', 0));
        $this->postJson($route, ['terms' => ''] + $data)->assertUnprocessable()->assertJsonValidationErrors('terms');
        $this->postJson($route, ['confirmed' => false] + $data)->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->postJson($route, $data)->assertRedirectToRoute('owner.conditions');
        $this->postJson($route, $data)->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->get($route)->assertInertia(fn ($page) => $page->where('version', 1)->where('history.data.0.terms', $data['terms']));
        $event = DB::table('access_events')->where('action', 'conditions.published')->sole();
        self::assertStringNotContainsString($data['terms'], json_encode($event));
        self::assertSame(1, app(AuditHistory::class)->listing($this->owner, __('commercial.eventConditionsPublished'), '')['total']);
    }

    public static function immutable(): iterable
    {
        yield ['agreement_conditions', 'terms'];
        yield ['tutor_payout_destinations', 'encrypted_phone'];
    }

    #[DataProvider('immutable')]
    public function test_the_database_blocks_rewrites_of_historical_settings(string $table, string $field): void
    {
        $this->parties();
        foreach (["DELETE FROM $table", "UPDATE $table SET $field=$field", "TRUNCATE $table CASCADE"] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                self::fail('Expected immutable settings.');
            } catch (QueryException $e) {
                self::assertSame('P0001', $e->getCode());
            }
            $this->assertDatabaseCount($table, 1);
        }
    }
}
