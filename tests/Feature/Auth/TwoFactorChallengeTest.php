<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorChallengeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
    }

    public function test_two_factor_challenge_redirects_to_login_when_not_authenticated(): void
    {
        $response = $this->get(route('two-factor.login'));

        $response->assertRedirect(route('login'));
    }

    public function test_two_factor_challenge_can_be_rendered(): void
    {
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $this->post(route('login'), [
            'mobile' => $user->mobile,
            'password' => UserFactory::password(),
        ]);

        $this->get(route('two-factor.login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/two-factor-challenge'),
            );
    }

    public function test_backup_code_authenticates_only_once(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $code = $user->recoveryCodes()[0];
        $login = ['mobile' => $user->mobile, 'password' => UserFactory::password()];
        $this->post(route('login.store'), $login)->assertRedirectToRoute('two-factor.login');
        $this->post(route('two-factor.login.store'), ['recovery_code' => $code])->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'));
        $this->post(route('login.store'), $login);
        $this->post(route('two-factor.login.store'), ['recovery_code' => $code])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_invalid_code_and_expired_password_proof_cannot_complete_sign_in(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->post(route('login.store'), ['mobile' => $user->mobile, 'password' => UserFactory::password()])
            ->assertRedirectToRoute('two-factor.login');
        $this->post(route('two-factor.login.store'), ['code' => 'invalid'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->travel(5)->minutes();
        $this->post(route('two-factor.login.store'), ['recovery_code' => $user->recoveryCodes()[0]])
            ->assertRedirectToRoute('login')->assertSessionMissing('login');
        $this->assertGuest();
        $this->assertTrue($user->recoveryCodes() === $user->fresh()->recoveryCodes());
    }

    public function test_account_status_is_rechecked_during_the_challenge(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->post(route('login.store'), ['mobile' => $user->mobile, 'password' => UserFactory::password()]);
        $user->suspended_at = now();
        $user->save();
        $this->post(route('two-factor.login.store'), ['recovery_code' => $user->recoveryCodes()[0]])->assertRedirectToRoute('login');
        $this->assertGuest();
    }

    public function test_setup_confirmation_regeneration_and_disable_require_a_recent_password(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('two-factor.enable'))->assertStatus(423);
        $this->post(route('password.confirm.store'), ['password' => UserFactory::password()])->assertSessionHasNoErrors();
        $this->postJson(route('two-factor.enable'))->assertSuccessful();
        $user->refresh();
        $this->assertFalse($user->hasEnabledTwoFactorAuthentication());
        $this->getJson(route('two-factor.qr-code'))->assertSuccessful()->assertJsonStructure(['svg', 'url']);
        $this->postJson(route('two-factor.confirm'), ['code' => 'bad'])->assertUnprocessable();
        $totp = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
        $this->postJson(route('two-factor.confirm'), ['code' => $totp])->assertSuccessful();
        $this->assertTrue($user->refresh()->hasEnabledTwoFactorAuthentication());
        $old = $user->recoveryCodes();
        $this->postJson(route('two-factor.regenerate-recovery-codes'))->assertSuccessful();
        $this->assertNotSame($old, $user->refresh()->recoveryCodes());
        $this->deleteJson(route('two-factor.disable'))->assertSuccessful();
        $this->assertFalse($user->refresh()->hasEnabledTwoFactorAuthentication());
    }
}
