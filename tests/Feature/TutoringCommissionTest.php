<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Access\ManageGrants;
use App\Actions\Access\ManageRoles;
use App\Data\TutoringQuote;
use App\Enums\AccountCategory;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Queries\TutoringPolicies;
use Database\Factories\UserFactory;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TutoringCommissionTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/owner/commission';

    private const EXAMPLE = ['policy' => 'new', 'amount' => '800.00', 'rate' => '5', 'rounding' => 'half_up', 'version' => 0];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
    }

    private function login(User $user, ?int $sessionVersion = null): void
    {
        $this->actingAs($user)->withSession([
            'member_version' => $sessionVersion ?? $user->session_version,
            'auth.password_confirmed_at' => now()->timestamp,
        ]);
        session()->save();
        $this->withCredentials()->withCookie(session()->getName(), session()->getId());
    }

    /** @return array{review:string,reason:string} */
    private function review(int $version = 0, string $rate = '5'): array
    {
        $review = $this->postJson(self::URL.'/preview', compact('rate', 'version') + self::EXAMPLE)
            ->assertOk()->assertJsonPath('version', $version + 1)->json('review');

        return ['review' => $review, 'reason' => 'correction'];
    }

    public function test_only_a_verified_current_owner_with_a_recent_password_can_use_the_calculator_or_publish(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL.'/preview', self::EXAMPLE)->assertUnauthorized();
        $this->postJson(self::URL.'/publish')->assertUnauthorized();
        $this->actingAs($this->owner)->getJson(self::URL)->assertStatus(423);
        $this->postJson(self::URL.'/publish')->assertStatus(423);
        $this->login($this->owner);
        $this->get(self::URL)->assertOk()->assertInertia(fn ($page) => $page->component('owner/commission')
            ->where('activePolicy', null)->where('history.total', 0));
        $request = $this->review();
        $staff = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Staff]);
        $role = app(ManageRoles::class)->create($this->owner, 'Reader', 'Read records', ['reviews.view'], 'team');
        app(ManageGrants::class)->assign($this->owner, $staff->id, 0, $role, DB::table('review_queues')->value('id'), null, 'coverage', 0);
        foreach ([User::factory()->create(), User::factory()->withTwoFactor()->create(['category' => AccountCategory::Staff]),
            $staff->refresh(), User::factory()->create(['category' => AccountCategory::Owner])] as $user) {
            $this->login($user);
            $this->getJson(self::URL)->assertForbidden();
            $this->postJson(self::URL.'/preview', self::EXAMPLE)->assertForbidden();
            $this->postJson(self::URL.'/publish', $request)->assertForbidden();
        }
        $this->login($this->owner, 999);
        $this->postJson(self::URL.'/publish', $request)->assertForbidden();
        $this->owner->forceFill(['suspended_at' => now()])->save();
        $this->login($this->owner);
        $this->postJson(self::URL.'/publish', $request)->assertForbidden();
        $this->assertDatabaseCount('tutoring_commission_policies', 0);
        $this->assertDatabaseHas('access_events', ['actor_id' => $staff->id, 'action' => 'access.denied']);
    }

    public function test_expired_preview_returns_the_owner_to_the_calculator_after_password_confirmation(): void
    {
        $this->login($this->owner->forceFill(['locale' => 'am']));
        $this->travel(901)->seconds();
        $this->postJson(self::URL.'/preview', self::EXAMPLE)
            ->assertStatus(423)->assertJsonPath('message', __('access.confirmHint', [], 'am'));
        $this->get(self::URL)->assertRedirectToRoute('password.confirm');
        $this->get(route('password.confirm'))->assertOk();
        $this->post(route('password.confirm.store'), ['password' => UserFactory::password()])
            ->assertRedirectToRoute('owner.commission');
        $this->get(self::URL)->assertOk();
        $this->postJson(self::URL.'/preview', self::EXAMPLE)->assertOk()->assertJsonPath('commission', 4000);
        $this->assertDatabaseCount('tutoring_commission_policies', 0);
    }

    public function test_commission_return_requires_the_exact_page_and_a_ready_owner(): void
    {
        foreach ([
            [$this->owner, self::URL.'?page=2'],
            [$this->owner, self::URL.'/publish'],
            [User::factory()->withTwoFactor()->create(['category' => AccountCategory::Staff]), self::URL],
            [User::factory()->create(['category' => AccountCategory::Owner]), self::URL],
        ] as [$user, $target]) {
            $this->withSession(['url.intended' => $target]);
            $this->login($user);
            $this->post(route('password.confirm.store'), ['password' => UserFactory::password()])
                ->assertRedirectToRoute('dashboard');
        }
    }

    public function test_financial_history_is_encrypted_and_reviews_are_bound_to_the_owner_session(): void
    {
        $this->login($this->owner);
        $this->get(self::URL, ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])
            ->assertOk()->assertJsonPath('encryptHistory', true);
        $review = $this->review();

        session()->regenerate();
        $this->login($this->owner);
        $this->postJson(self::URL.'/publish', $review)->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertDatabaseCount('tutoring_commission_policies', 0);
        $this->post(self::URL.'/publish', $this->review())->assertRedirectToRoute('owner.commission');
        $this->assertDatabaseCount('tutoring_commission_policies', 1);
    }

    public function test_a_paid_quote_needs_a_published_policy(): void
    {
        $this->expectException(DomainException::class);
        app(TutoringPolicies::class)->paid(80000, 'ETB');
    }

    public function test_b17_preview_is_side_effect_free_and_history_retains_the_accepted_amounts(): void
    {
        $this->login($this->owner);
        $preview = $this->postJson(self::URL.'/preview', self::EXAMPLE)->assertOk()
            ->assertJson(['version' => 1, 'total' => 80000, 'rateBps' => 500, 'rounding' => 'half_up', 'commission' => 4000, 'net' => 76000]);
        $this->assertDatabaseCount('tutoring_commission_policies', 0);
        $this->assertDatabaseCount('access_events', 0);
        $request = ['review' => $preview->json('review'), 'reason' => 'other'];
        $this->post(self::URL.'/publish', $request)->assertRedirectToRoute('owner.commission')->assertSessionHas('workspace_notice', 'eventCommissionPublished');
        $this->postJson(self::URL.'/publish', $request)->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->postJson(self::URL.'/preview', self::EXAMPLE)->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertDatabaseHas('tutoring_commission_policies', TutoringQuote::TERMS + ['version' => 1, 'published_by' => $this->owner->id, 'rate_bps' => 500]);

        $policies = app(TutoringPolicies::class);
        $accepted = $policies->paid(30_000 + 50_000, 'ETB');
        $this->post(self::URL.'/publish', $this->review(1, '8.25'))->assertSessionHasNoErrors();
        self::assertSame([4000, 76000, 1], [$accepted->commission, $accepted->net, $accepted->version]);
        self::assertSame(6_600, $policies->paid(80000, 'ETB')->commission);
        self::assertEquals($accepted, $policies->paid(80000, 'ETB', $accepted->version));
        self::assertSame(0, TutoringQuote::voluntary(0, 'ETB')->net);
        $this->postJson(self::URL.'/preview', ['policy' => '1', 'amount' => '800', 'version' => 2])
            ->assertOk()->assertJson(['commission' => 4000, 'net' => 76000])->assertJsonMissingPath('review');
        $this->get(self::URL)->assertInertia(fn ($page) => $page->where('activePolicy.id', 2)->where('history.total', 2)
            ->where('history.data.1.rateBps', 500)->where('history.data.0.rateBps', 825));
        $this->assertDatabaseHas('access_events', ['action' => 'commission.created', 'reference' => '1', 'reason' => 'other']);
        $this->assertDatabaseHas('access_events', ['action' => 'commission.published', 'reference' => '2', 'reason' => 'correction']);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('ai_usage', 0);
    }

    public function test_invalid_inputs_unknown_fields_expired_and_forged_reviews_are_refused(): void
    {
        $this->login($this->owner);
        foreach ([
            ['amount' => '-1'], ['amount' => '0'], ['amount' => '1.201'], ['amount' => 8.00], ['amount' => '9e2'],
            ['amount' => '10000000000000'], ['amount' => ['800']], ['rate' => '100.01'], ['rate' => '1.005'],
            ['rate' => '-5'], ['rate' => ''], ['rounding' => 'unknown'], ['version' => true], ['currency' => 'USD'],
            ['recipient' => 'owner'], ['payment_route' => 'cash'], ['net' => -1], ['commission' => 2], ['policy' => '4'],
        ] as $invalid) {
            $this->postJson(self::URL.'/preview', $invalid + self::EXAMPLE)->assertUnprocessable();
        }
        $review = $this->review();
        foreach ([['review' => 'corrupt'], ['reason' => ''], ['net' => 3], ['rate' => '50'], ['currency' => 'USD']] as $change) {
            $this->postJson(self::URL.'/publish', $change + $review)->assertUnprocessable();
        }
        $this->assertDatabaseHas('access_events', ['action' => 'commission.denied', 'outcome' => 'denied']);
        $this->travel(16)->minutes();
        $this->login($this->owner);
        $this->postJson(self::URL.'/publish', $review)->assertUnprocessable();
        $this->assertDatabaseCount('tutoring_commission_policies', 0);
    }

    public function test_financial_terms_cannot_be_mutated_and_failed_publication_preserves_the_previous_policy(): void
    {
        $this->login($this->owner);
        $this->post(self::URL.'/publish', $this->review(0, '0'))->assertSessionHasNoErrors();
        foreach ([
            'UPDATE tutoring_commission_policies SET rate_bps = 51' => 'P0001',
            'DELETE FROM tutoring_commission_policies' => 'P0001',
            // PostgreSQL checks the new revision foreign key before running the
            // trigger. CASCADE reaches the original policy protection as well.
            'TRUNCATE tutoring_commission_policies' => '0A000',
            'TRUNCATE tutoring_commission_policies CASCADE' => 'P0001',
        ] as $sql => $state) {
            try {
                DB::transaction(static fn () => DB::statement($sql));
                self::fail('Published financial history must be immutable.');
            } catch (QueryException $e) {
                self::assertSame($state, $e->getCode());
                self::assertStringContainsString(
                    $state === 'P0001' ? 'Published tutoring policies are immutable' : 'agreement_revisions',
                    $e->getMessage(),
                );
            }
        }
        $review = $this->review(1, '2.25');
        DB::statement("ALTER TABLE access_events ADD CONSTRAINT test_audit_failure CHECK (action <> 'commission.published') NOT VALID");
        $this->postJson(self::URL.'/publish', $review)->assertStatus(503);
        $this->assertDatabaseCount('tutoring_commission_policies', 1);
        self::assertSame(0, app(TutoringPolicies::class)->paid(80000, 'ETB')->commission);
        $this->assertDatabaseMissing('access_events', ['action' => 'commission.created', 'reference' => '2']);
        $this->assertDatabaseHas('access_events', ['action' => 'access.failed', 'outcome' => 'failed']);
    }
}
