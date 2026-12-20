<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use App\Models\User;
use App\Support\Localization\Languages;
use Database\Factories\UserFactory;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;

final class LanguagePreferenceTest extends LocalizedTestCase
{
    public function test_only_approved_languages_are_offered_and_browser_detection_is_a_fallback(): void
    {
        $this->assertEqualsCanonicalizing(['en', 'am', 'om', 'ti', 'so', 'aa'], array_keys(Languages::SUPPORTED));
        $this->get(route('login'))->assertOk()->assertHeader('Content-Language', 'en');
        $this->withUnencryptedCookie('locale', '../am')->get(route('login'), ['Accept-Language' => 'fr, aa;q=0'])
            ->assertHeader('Content-Language', 'en');
        $this->get(route('login'), ['Accept-Language' => 'fr, so;q=0.3, om-ET;q=0.9'])
            ->assertHeader('Content-Language', 'om');
    }

    #[DataProvider('languages')]
    public function test_guest_switch_returns_flat_translations_and_survives_refresh_and_session_loss(string $locale): void
    {
        $this->withHeader('Accept-Language', $this->otherLanguage($locale));
        $response = $this->postJson(route('language.update'), ['locale' => $locale])
            ->assertOk()->assertHeader('Content-Language', $locale)
            ->assertPlainCookie('locale', $locale)->assertCookieNotExpired('locale')
            ->assertJsonPath('locale', $locale)
            ->assertJsonPath('messages.signIn', $this->line($locale, 'common.signIn'))
            ->assertJsonPath('messages.join', $this->line($locale, 'access.join'))
            ->assertJsonPath('messages.save', $this->line($locale, 'account.save'));
        $this->assertContainsOnlyString($response->json('messages'));
        $this->get(route('register'))->assertOk()->assertHeader('Content-Language', $locale);
        $this->flushSession();
        $this->withUnencryptedCookie('locale', $response->getCookie('locale', false)->getValue())
            ->get(route('login'))->assertOk()->assertHeader('Content-Language', $locale);
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    #[DataProvider('languages')]
    public function test_explicit_choice_survives_login_and_logout_without_changing_the_next_account(string $locale): void
    {
        $other = $this->otherLanguage($locale);
        [$member, $next] = User::factory(2)->create(['locale' => $other]);
        $this->postJson(route('language.update'), ['locale' => $locale])->assertOk();
        $this->post(route('login.store'), ['mobile' => $member->mobile, 'password' => UserFactory::password()])
            ->assertRedirectToRoute('dashboard')->assertPlainCookie('locale', $locale);
        $this->assertAuthenticatedAs($member);
        $this->assertSame($locale, $member->refresh()->locale);

        $this->withUnencryptedCookie('locale', $locale);
        $logout = $this->post(route('logout'))->assertRedirect();
        if ($logout->getCookie('locale', false)) {
            $logout->assertPlainCookie('locale', $locale)->assertCookieNotExpired('locale');
        }
        $this->assertGuest();
        $this->get(route('login'))->assertOk()->assertHeader('Content-Language', $locale);
        $this->withHeader('Accept-Language', $locale)
            ->post(route('login.store'), ['mobile' => $next->mobile, 'password' => UserFactory::password()])
            ->assertRedirectToRoute('dashboard')->assertPlainCookie('locale', $other);
        $this->get(route('dashboard'))->assertOk()->assertHeader('Content-Language', $other);
        $this->assertSame($other, $next->refresh()->locale);
        $this->assertAuthenticatedAs($next);
    }

    #[DataProvider('languages')]
    public function test_only_the_authenticated_members_preference_can_change(string $locale): void
    {
        $other = $this->otherLanguage($locale);
        $owner = User::factory()->withTwoFactor()->create(['locale' => $other])->refresh();
        $someoneElse = User::factory()->create(['locale' => $other]);
        $identity = Arr::except($owner->getRawOriginal(), ['locale', 'updated_at']);
        $this->actingAs($owner);
        foreach (['id', 'user_id', 'member_id', 'account_id', 'role', 'is_admin'] as $field) {
            $this->postJson(route('language.update'), ['locale' => $locale, $field => $someoneElse->id])
                ->assertUnprocessable();
        }
        $this->assertSame($other, $owner->refresh()->locale);
        $this->postJson(route('language.update'), ['locale' => $locale])
            ->assertOk()->assertPlainCookie('locale', $locale)->assertJsonPath('locale', $locale);
        $this->assertSame($locale, $owner->refresh()->locale);
        $this->assertTrue($identity === Arr::except($owner->getRawOriginal(), ['locale', 'updated_at']));
        $this->assertSame($other, $someoneElse->refresh()->locale);
        $this->assertDatabaseCount('users', 2);
        $this->assertAuthenticatedAs($owner);
        $this->withUnencryptedCookie('locale', $other)->get(route('profile.edit'))
            ->assertOk()->assertHeader('Content-Language', $locale);
    }

    #[DataProvider('languages')]
    public function test_malformed_or_unsupported_choices_do_not_replace_a_saved_language(string $locale): void
    {
        $owner = User::factory()->create(['locale' => $locale]);
        $this->actingAs($owner);
        foreach (['fr', '../am', 'am-ET', ' om ', 'EN', ['om'], null, false, 1] as $invalid) {
            $this->postJson(route('language.update'), ['locale' => $invalid])
                ->assertUnprocessable()->assertJsonPath('errors.locale.0', $this->line($locale, 'validation.locale'));
        }
        $this->assertSame($locale, $owner->refresh()->locale);
        $this->assertAuthenticatedAs($owner);
    }
}
