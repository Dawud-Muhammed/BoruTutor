<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\SmsOutbox;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Passkeys\Passkeys;
use Tests\TestCase;

final class MemberAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_and_suspended_accounts_are_denied_on_each_entry_path(): void
    {
        foreach ([User::factory()->unverified()->create(), User::factory()->create(['suspended_at' => now()])] as $user) {
            $this->post(route('login.store'), ['mobile' => $user->mobile, 'password' => UserFactory::password()])
                ->assertSessionHasErrors('mobile');
            $this->assertGuest();
            $key = $user->passkeys()->create(['name' => 'Demo', 'credential_id' => Str::random(), 'credential' => []]);
            $this->assertFalse(Passkeys::allowsLogin(request(), $key));
            foreach (['dashboard', 'profile.edit', 'security.edit', 'appearance.edit', 'two-factor.recovery-codes', 'passkey.registration-options', 'password.confirm'] as $route) {
                $this->actingAs($user)->get(route($route))->assertRedirectToRoute('login');
                $this->assertGuest();
            }
            $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Other', 'email' => null])->assertRedirectToRoute('login');
            $this->assertSame($user->name, $user->fresh()->name);
        }
    }

    public function test_legacy_enrolment_requires_all_proofs_preserves_the_record_and_closes_the_transition(): void
    {
        Queue::fake();
        $user = User::factory()->withTwoFactor()->create(['mobile' => null, 'mobile_verified_at' => null]);
        $key = $user->passkeys()->create(['name' => 'Demo', 'credential_id' => Str::random(), 'credential' => []]);
        $data = ['mobile' => '0712345678', 'email' => $user->email, 'password' => UserFactory::password(), 'operation_id' => (string) Str::uuid()];
        $this->post(route('legacy.store'), $data)->assertSessionHasErrors('email');
        $this->post(route('legacy.store'), ['password' => Str::random()] + $data)->assertSessionHasErrors('email');
        $this->assertDatabaseCount('sms_outbox_messages', 0);
        $proof = ['recovery_code' => $user->recoveryCodes()[0]] + $data;
        $taken = User::factory()->create();
        $this->post(route('legacy.store'), ['mobile' => $taken->mobile] + $proof)->assertSessionHasErrors('mobile');
        $this->assertTrue($user->fresh()->recoveryCodes() === $user->recoveryCodes());
        $this->post(route('legacy.store'), $proof)->assertRedirectToRoute('verification.notice');
        $this->post(route('legacy.store'), $proof)->assertRedirectToRoute('verification.notice');
        $this->assertGuest();
        $this->assertNull($user->fresh()->mobile);
        $this->get(route('dashboard'))->assertRedirectToRoute('login');
        $this->post(route('verification.verify'), ['code' => SmsOutbox::sole()->code])->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($user);
        $updated = $user->fresh();
        $this->assertSame('+251712345678', $updated->mobile);
        $this->assertSame($user->password, $updated->password);
        $this->assertSame($user->two_factor_secret, $updated->two_factor_secret);
        $this->assertNotSame($user->recoveryCodes(), $updated->recoveryCodes());
        $this->assertTrue(Passkeys::allowsLogin(request(), $key->fresh()));
        $this->post(route('logout'));
        $this->travel(61)->seconds();
        $data['operation_id'] = (string) Str::uuid();
        $this->post(route('legacy.store'), ['recovery_code' => $updated->recoveryCodes()[0]] + $data)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_legacy_accounts_that_differ_only_by_case_require_exact_email(): void
    {
        Queue::fake();
        $legacy = ['mobile' => null, 'mobile_verified_at' => null];
        User::factory()->create(['email' => 'member@example.test'] + $legacy);
        $user = User::factory()->create(['email' => 'Member@example.test'] + $legacy);
        $data = ['mobile' => '0712345678', 'password' => UserFactory::password(), 'operation_id' => (string) Str::uuid()];
        $this->post(route('legacy.store'), ['email' => 'MEMBER@example.test'] + $data)->assertSessionHasErrors('email');
        $this->post(route('legacy.store'), ['email' => $user->email] + $data)->assertRedirectToRoute('verification.notice');
        $this->post(route('verification.verify'), ['code' => SmsOutbox::sole()->code])->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_identity_change_only_after_password_and_destination_proof(): void
    {
        Queue::fake();
        $user = User::factory()->create(['mobile' => '+251911222333']);
        $data = ['mobile' => '0712345678', 'operation_id' => (string) Str::uuid()];
        $this->post(route('mobile.store'), $data)->assertRedirectToRoute('login');
        $this->actingAs($user)->post(route('mobile.store'), $data)->assertSessionHasErrors('current_password');
        $this->post(route('mobile.store'), ['current_password' => UserFactory::password()] + $data)->assertRedirectToRoute('verification.notice');
        $this->assertSame($user->mobile, $user->fresh()->mobile);
        $code = SmsOutbox::sole()->code;
        $this->post(route('verification.verify'), ['code' => sprintf('%06d', ((int) $code + 1) % 1000000)])->assertSessionHasErrors('code');
        $this->assertSame($user->mobile, $user->fresh()->mobile);
        $this->post(route('verification.verify'), ['code' => $code])->assertRedirectToRoute('profile.edit');
        $this->assertSame('+251712345678', $user->fresh()->mobile);
        $this->assertTrue($user->fresh()->hasVerifiedMobile());
        $this->assertDatabaseHas('security_events', ['user_id' => $user->id, 'event' => 'change.verified']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_other_sessions_requires_confirmation_and_rejects_another_members_target(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        foreach ([$user, $other] as $member) {
            DB::table('sessions')->insert(['id' => Str::random(), 'user_id' => $member->id, 'payload' => '', 'last_activity' => time()]);
        }
        $this->actingAs($user)->delete(route('sessions.destroy'))->assertRedirectToRoute('password.confirm');
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->delete(route('sessions.destroy'), ['user_id' => $other->id])->assertSessionHasErrors();
        $this->assertDatabaseCount('sessions', 2);
        $this->delete(route('sessions.destroy'))->assertRedirectToRoute('security.edit');
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $other->id]);
        $this->withSession(['member_version' => 0])->actingAs($user->fresh())->get(route('dashboard'))->assertRedirectToRoute('login');
    }

    public function test_passkey_removal_and_profile_mutations_are_owner_only(): void
    {
        $owner = User::factory()->create();
        $key = $owner->passkeys()->create(['name' => 'Demo', 'credential_id' => Str::random(), 'credential' => []]);
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('passkey.destroy', $key))->assertForbidden();
        $this->assertModelExists($key);
        $this->patch(route('profile.update'), ['id' => $owner->id, 'name' => 'Other', 'email' => null])->assertSessionHasErrors();
        $this->assertSame($owner->name, $owner->fresh()->name);
    }

    public function test_direct_email_endpoints_are_retired_and_public_access_does_not_include_the_development_inbox(): void
    {
        foreach (['/email/verify', '/email/verify/1/test', '/reset-password/token', '/sms-catcher', '/sms-catcher/api/messages', '/_inertia/devtools/entries'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->post('/email/verification-notification')->assertNotFound();
        $this->post(route('login.store'), ['email' => User::factory()->create()->email, 'password' => UserFactory::password()])->assertSessionHasErrors('mobile');
        $this->assertGuest();
    }

    public function test_valid_internal_destination_is_restored_and_unsafe_destination_is_rejected(): void
    {
        $user = User::factory()->create();
        foreach ([['https://other.invalid', 'dashboard'], ['//other.invalid', 'dashboard'], [route('login'), 'dashboard'], [route('profile.edit'), 'profile.edit']] as [$target,$expected]) {
            $this->withSession(['url.intended' => $target]);
            $before = session()->getId();
            $this->post(route('login.store'), ['mobile' => '0'.substr($user->mobile, 4), 'password' => UserFactory::password()])->assertRedirectToRoute($expected);
            $this->assertNotSame($before, session()->getId());
            $this->post(route('logout'));
        }
    }

    public function test_amharic_login_validation_and_safe_shared_props(): void
    {
        $this->withUnencryptedCookie('locale', 'am')->post(route('login.store'), ['mobile' => 'bad'])->assertSessionHasErrors(['mobile' => __('auth.mobile', [], 'am')]);
        $user = User::factory()->withTwoFactor()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('locale', 'am')->where('auth.user.mobile_verified', true)
            ->missing('auth.user.two_factor_secret')->missing('auth.user.password')->missing('auth.user.remember_token')
            ->missing('auth.user.two_factor_recovery_codes'))->assertDontSee($user->mobile);
    }
}
