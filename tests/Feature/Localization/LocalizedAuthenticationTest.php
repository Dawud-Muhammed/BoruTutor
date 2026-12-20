<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

final class LocalizedAuthenticationTest extends LocalizedTestCase
{
    #[DataProvider('languages')]
    public function test_credentials_and_suspension_have_the_same_error_and_switching_cannot_reset_limits(string $locale): void
    {
        config(['mobile.request_limit' => 2]);
        $user = User::factory()->create();
        $error = $this->line($locale, 'auth.failed');
        $this->withUnencryptedCookie('locale', $locale)->post(route('login.store'), [
            'mobile' => $user->mobile, 'password' => Str::random(),
        ])->assertSessionHasErrors(['mobile' => $error])->assertSessionMissingInput(['password', 'mobile']);
        $user->suspended_at = now();
        $user->save();
        $credentials = ['mobile' => $user->mobile, 'password' => UserFactory::password()];
        $this->post(route('login.store'), $credentials)->assertSessionHasErrors(['mobile' => $error]);
        $this->postJson(route('language.update'), ['locale' => $this->otherLanguage($locale)])->assertOk();
        $this->post(route('login.store'), $credentials)->assertTooManyRequests();
        $this->get(route('dashboard'))->assertRedirectToRoute('login');
        $this->actingAs($user)->postJson(route('language.update'), ['locale' => $locale])->assertForbidden();
        $this->assertNull($user->refresh()->locale);
        $this->assertGuest();
    }

    #[DataProvider('languages')]
    public function test_switching_during_two_factor_sign_in_does_not_grant_access_before_proof(string $locale): void
    {
        $member = User::factory()->withTwoFactor()->create(['locale' => $this->otherLanguage($locale)]);
        $this->post(route('login.store'), ['mobile' => $member->mobile, 'password' => UserFactory::password()])
            ->assertRedirectToRoute('two-factor.login');
        $this->postJson(route('language.update'), ['locale' => $locale])->assertOk();
        $this->post(route('two-factor.login.store'), ['code' => 'invalid'])
            ->assertSessionHasErrors(['code' => $this->line($locale, 'The provided two factor authentication code was invalid.')]);
        $this->post(route('two-factor.login.store'), ['recovery_code' => Str::random()])
            ->assertSessionHasErrors(['recovery_code' => $this->line($locale, 'The provided two factor recovery code was invalid.')]);
        $this->assertGuest();
        $this->assertSame($this->otherLanguage($locale), $member->refresh()->locale);
        $this->post(route('two-factor.login.store'), ['recovery_code' => $member->recoveryCodes()[0]])
            ->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($member);
        $this->assertSame($locale, $member->refresh()->locale);
    }

    #[DataProvider('languages')]
    public function test_invalid_passkey_formats_return_the_translated_application_error(string $locale): void
    {
        $this->withCredentials()->withUnencryptedCookie('locale', $locale)
            ->postJson(route('passkey.login'), ['credential' => [
                'id' => 'invalid', 'rawId' => 'invalid', 'type' => 'public-key', 'response' => ['invalid'],
            ]])->assertUnprocessable()->assertJsonPath('errors.credential.0', $this->line($locale, 'Invalid credential format.'));
        $this->assertGuest();
    }

    #[DataProvider('languages')]
    public function test_google_cancellation_replay_and_success_preserve_the_selected_language(string $locale): void
    {
        Http::preventStrayRequests();
        config(['services.google.client_id' => Str::random(32), 'services.google.client_secret' => Str::random(48)]);
        $this->postJson(route('language.update'), ['locale' => $locale])->assertOk();
        $state = $this->googleState($locale);
        $this->get(route('google.callback', ['state' => $state, 'error' => 'access_denied']))
            ->assertRedirectToRoute('login')->assertSessionHasErrors(['google' => $this->line($locale, 'google.cancelled')]);
        $this->get(route('google.callback', ['state' => $state, 'code' => Str::random()]))
            ->assertSessionHasErrors(['google' => $this->line($locale, 'google.expired')]);
        Http::assertNothingSent();
        $this->assertGuest();

        $subject = Str::random(24);
        $member = User::factory()->create(['google_id_hash' => hash('sha256', $subject)]);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => Str::random(40)]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => $subject]),
        ]);
        $this->get(route('google.callback', ['state' => $this->googleState($locale), 'code' => Str::random()]))
            ->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($member);
        $this->assertSame($locale, $member->refresh()->locale);
        $this->assertDatabaseCount('users', 1);
    }

    private function googleState(string $locale): string
    {
        $response = $this->post(route('google.start'))->assertRedirect()->assertHeader('Content-Language', $locale);
        $url = $response->headers->get('Location');
        $this->assertSame('accounts.google.com', parse_url($url, PHP_URL_HOST));
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        return $query['state'];
    }
}
