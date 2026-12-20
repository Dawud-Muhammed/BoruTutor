<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Preferences\UpdateDisplayPreferences;
use App\Data\DisplayPreferences;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

final class DisplayPreferenceTest extends TestCase
{
    use RefreshDatabase;

    private const CHOICES = [
        'appearance' => 'dark',
        'textSize' => 175,
        'contrast' => true,
        'reducedMotion' => true,
        'spacing' => true,
        'emphasizeLinks' => true,
        'simplified' => true,
        'calendar' => 'ethiopian',
    ];

    public function test_guest_changes_merge_with_the_original_theme_and_survive_navigation_until_reset(): void
    {
        $this->withCredentials()->withUnencryptedCookie('appearance', 'dark')->withHeader('X-Preference-Scope', 'guest');
        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('preferences.appearance', 'dark'));
        $response = $this->patchJson(route('preferences.update'), ['textSize' => 200, 'spacing' => true])
            ->assertOk()->assertExactJson(['preferences' => [
                'appearance' => 'dark', 'spacing' => true, 'textSize' => 200,
            ] + DisplayPreferences::DEFAULTS]);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->patchJson(route('preferences.update'), ['reducedMotion' => true])->assertOk();
        $this->get(route('register'))->assertInertia(fn ($page) => $page
            ->where('preferences.appearance', 'dark')->where('preferences.textSize', 200)
            ->where('preferences.spacing', true)->where('preferences.reducedMotion', true));
        $this->patchJson(route('preferences.update'), DisplayPreferences::DEFAULTS)
            ->assertExactJson(['preferences' => DisplayPreferences::DEFAULTS]);
        $this->get(route('login'))->assertInertia(fn ($page) => $page->where('preferences', DisplayPreferences::DEFAULTS));
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_guest_and_two_members_on_the_same_device_have_independent_preferences(): void
    {
        [$first, $second] = User::factory(2)->create();
        $this->patchJson(route('preferences.update'), ['appearance' => 'light', 'spacing' => true], ['X-Preference-Scope' => 'guest'])
            ->assertOk();
        $this->login($first);
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('preferences', DisplayPreferences::DEFAULTS));
        $this->patchJson(route('preferences.update'), self::CHOICES, ['X-Preference-Scope' => (string) $first->id])
            ->assertOk()->assertExactJson(['preferences' => self::CHOICES])->assertCookieMissing('appearance');
        $this->assertTrue($first->refresh()->display_preferences === self::CHOICES);
        $this->assertFalse(str_contains($first->getRawOriginal('display_preferences'), 'textSize'));
        $this->assertArrayNotHasKey('display_preferences', $first->toArray());
        $this->assertArrayNotHasKey('display_revision', $first->toArray());
        $this->post(route('logout'))->assertRedirect();
        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('preferences', DisplayPreferences::DEFAULTS));

        $this->login($second);
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('preferences', DisplayPreferences::DEFAULTS));
        foreach (['guest', (string) $first->id] as $scope) {
            $this->patchJson(route('preferences.update'), self::CHOICES, ['X-Preference-Scope' => $scope])->assertConflict();
        }
        $this->assertNull($second->refresh()->display_preferences);
        $this->assertSame(0, $second->display_revision);
        $this->post(route('logout'))->assertRedirect();
        $this->flushSession();
        $this->login($first);
        $this->get(route('appearance.edit'))->assertInertia(fn ($page) => $page
            ->where('preferences', self::CHOICES)
            ->missing('auth.user.display_preferences')->missing('auth.user.display_revision'));
    }

    private function login(User $member): void
    {
        $this->post(route('login.store'), ['mobile' => $member->mobile, 'password' => UserFactory::password()])
            ->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($member);
    }

    public function test_invalid_or_extra_fields_are_rejected_without_a_partial_update(): void
    {
        $actor = User::factory()->create(['locale' => 'am']);
        $this->actingAs($actor)->patchJson(route('preferences.update'), self::CHOICES)->assertConflict();
        $this->withHeader('X-Preference-Scope', (string) $actor->id);
        foreach ([
            [], ['appearance' => ' dark '], ['appearance' => 'auto'], ['appearance' => null],
            ['calendar' => 'ethiopic'], ['calendar' => ' Gregorian '], ['calendar' => ['gregorian']], ['calendar' => true],
            ['textSize' => '125'], ['textSize' => 110], ['textSize' => 250],
            ['contrast' => 1], ['spacing' => 'true'], ['simplified' => []],
            ['appearance' => 'light', 'diagnosis' => true], ['member_id' => $actor->id], ['display_revision' => 5],
        ] as $invalid) {
            $this->patchJson(route('preferences.update'), $invalid)
                ->assertUnprocessable()->assertJsonPath('errors.preferences.0', __('common.preferencesError', [], 'am'));
        }
        foreach (['user_id', 'role', 'session_version'] as $field) {
            $this->patchJson(route('preferences.update'), [$field => 1] + self::CHOICES)->assertUnprocessable();
        }
        $this->assertNull($actor->refresh()->display_preferences);
        $this->assertSame(0, $actor->display_revision);
        $this->assertSame('am', $actor->locale);
        $this->assertSame(0, $actor->session_version);
    }

    public function test_guest_calendar_persists_for_the_session_and_does_not_override_a_member(): void
    {
        $this->patchJson(route('preferences.update'), ['calendar' => 'ethiopian'], ['X-Preference-Scope' => 'guest'])
            ->assertOk()->assertJsonPath('preferences.calendar', 'ethiopian');
        $this->get(route('login'))->assertInertia(fn ($page) => $page->where('preferences.calendar', 'ethiopian'));

        $member = User::factory()->create(['display_preferences' => ['appearance' => 'dark']]);
        $this->login($member);
        $this->get(route('appearance.edit'))->assertInertia(fn ($page) => $page
            ->where('preferences.calendar', 'gregorian')->where('preferences.appearance', 'dark'));
    }

    public function test_calendar_and_language_changes_keep_the_other_choice_and_the_original_instant(): void
    {
        $member = User::factory()->create(['locale' => 'am']);
        $instant = $member->refresh()->created_at;
        $scope = (string) $member->id;
        $this->actingAs($member)->patchJson(route('preferences.update'), ['calendar' => 'ethiopian'], ['X-Preference-Scope' => $scope])
            ->assertOk()->assertJsonPath('preferences.calendar', 'ethiopian');
        $this->assertSame('am', $member->refresh()->locale);
        $this->postJson(route('language.update'), ['locale' => 'om'], ['X-Language-Scope' => $scope])->assertOk();
        $this->get(route('appearance.edit'))->assertInertia(fn ($page) => $page
            ->where('preferences.calendar', 'ethiopian')->where('locale', 'om'));
        $this->patchJson(route('preferences.update'), ['calendar' => 'gregorian'], ['X-Preference-Scope' => $scope])
            ->assertOk()->assertJsonPath('preferences.calendar', 'gregorian');
        $this->assertSame('om', $member->refresh()->locale);
        $this->assertNull($member->display_preferences);
        $this->assertSame($instant?->toISOString(), $member->created_at?->toISOString());
    }

    public function test_stale_member_snapshots_merge_independent_changes_and_retries_do_not_increment_the_revision(): void
    {
        $member = User::factory()->create();
        $secondTab = $member->fresh();
        $update = app(UpdateDisplayPreferences::class);
        $update->execute($member, ['appearance' => 'dark']);
        $this->assertSame(1, $member->display_revision);
        $expected = ['appearance' => 'dark', 'textSize' => 125] + DisplayPreferences::DEFAULTS;
        $this->assertEquals($expected, $update->execute($secondTab, ['textSize' => 125]));
        $this->assertEquals($expected, $update->execute($member, ['appearance' => 'dark']));
        $this->assertSame(2, $member->refresh()->display_revision);
        $this->assertSame(DisplayPreferences::DEFAULTS, $update->execute($member, DisplayPreferences::DEFAULTS));
        $this->assertSame(3, $member->refresh()->display_revision);
        $this->assertNull($member->display_preferences);
    }

    public function test_rollback_does_not_publish_an_uncommitted_preference_or_revision(): void
    {
        $member = User::factory()->create()->refresh();
        DB::beginTransaction();
        try {
            app(UpdateDisplayPreferences::class)->execute($member, self::CHOICES);
            $this->assertSame(1, $member->fresh()->display_revision);
        } finally {
            DB::rollBack();
        }
        $this->assertSame(0, $member->display_revision);
        $this->assertNull($member->display_preferences);
        $this->assertSame(0, $member->refresh()->display_revision);
        $this->assertNull($member->display_preferences);
    }

    public function test_the_action_rejects_invalid_changes_even_outside_an_http_controller(): void
    {
        $this->expectException(ValidationException::class);
        app(UpdateDisplayPreferences::class)->execute(User::factory()->create(), ['appearance' => 'dark', 'locale' => 'aa']);
    }

    public function test_the_action_rechecks_the_locked_owner_after_revocation(): void
    {
        $member = User::factory()->create();
        User::whereKey($member->id)->increment('session_version');
        $this->expectException(AuthorizationException::class);
        app(UpdateDisplayPreferences::class)->execute($member, self::CHOICES);
    }

    public function test_a_saved_revision_prevents_destructive_rollback_even_after_reset(): void
    {
        $member = User::factory()->create();
        $update = app(UpdateDisplayPreferences::class);
        $update->execute($member, self::CHOICES);
        $update->execute($member, DisplayPreferences::DEFAULTS);
        $this->expectException(LogicException::class);
        (require database_path('migrations/2026_12_19_000003_add_display_preferences_to_users.php'))->down();
    }
}
