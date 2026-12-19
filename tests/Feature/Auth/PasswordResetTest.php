<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\SmsOutbox;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function requestCode(string $mobile): void
    {
        $this->post(route('password.recover'), ['mobile' => $mobile, 'operation_id' => (string) Str::uuid()])
            ->assertSessionHasNoErrors()->assertRedirectToRoute('verification.notice');
    }

    public function test_recovery_does_not_disclose_membership(): void
    {
        $this->freezeTime();
        $this->get(route('password.request'))->assertOk();
        $mobile = '+251911222333';
        $this->requestCode($mobile);
        $screen = fn () => $this->get(route('verification.notice'), ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])->assertOk()->json('props');
        $unknown = $screen();
        $this->assertDatabaseCount('sms_outbox_messages', 0);
        User::factory()->create(['mobile' => $mobile]);
        $this->requestCode($mobile);
        $known = $screen();
        $this->assertEquals($unknown, $known);
        $this->assertDatabaseCount('sms_outbox_messages', 1);
    }

    public function test_password_reset_needs_a_single_use_grant_and_preserves_other_factors(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $token = $user->remember_token;
        $secret = $user->two_factor_secret;
        $recovery = $user->two_factor_recovery_codes;
        DB::table('passkeys')->insert(['name' => 'Demo', 'user_id' => $user->id, 'credential_id' => Str::random(), 'credential' => '{}']);
        DB::table('sessions')->insert(['id' => Str::random(), 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $new = UserFactory::password().'new';
        $password = ['password' => $new, 'password_confirmation' => $new];
        $this->get(route('password.reset'))->assertRedirectToRoute('password.request');
        $this->post(route('password.update'), $password)->assertForbidden();
        $this->requestCode($user->mobile);
        $code = SmsOutbox::sole()->code;
        $this->post(route('verification.verify'), ['code' => sprintf('%06d', ((int) $code + 1) % 1000000)])->assertSessionHasErrors('code');
        $this->post(route('verification.verify'), ['code' => $code])->assertRedirectToRoute('password.reset');
        $this->get(route('password.reset'))->assertOk()->assertDontSee($code);
        $grantSession = session()->all();
        $this->post(route('password.update'), $password)->assertSessionHasNoErrors()->assertRedirectToRoute('login');
        $this->assertGuest();
        $user->refresh();
        $this->assertTrue(Hash::check($new, $user->password));
        $this->assertFalse(Hash::check(UserFactory::password(), $user->password));
        $this->assertNotSame($token, $user->remember_token);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertSame($recovery, $user->two_factor_recovery_codes);
        $this->assertSame(1, $user->passkeys()->count());
        $this->withSession($grantSession)->post(route('password.update'), $password)->assertSessionHasErrors('password');
        $this->assertSame(1, DB::table('security_events')->where('event', 'recovery.completed')->count());
    }

    public function test_expired_authorization_cannot_change_password(): void
    {
        $user = User::factory()->create();
        $this->requestCode($user->mobile);
        $this->post(route('verification.verify'), ['code' => SmsOutbox::sole()->code])->assertRedirectToRoute('password.reset');
        $this->travel(6)->minutes();
        $expired = session()->all();
        $this->get(route('verification.notice'))->assertRedirectToRoute('password.reset');
        $this->get(route('password.reset'))->assertRedirectToRoute('password.request')->assertSessionMissing('reset_grant');
        $this->withSession($expired);
        $new = UserFactory::password().'new';
        $this->post(route('password.update'), ['password' => $new, 'password_confirmation' => $new])->assertRedirectToRoute('password.request');
        $this->assertSame($user->password, $user->fresh()->password);
    }

    public function test_identical_retry_cannot_destroy_a_resend_or_grant(): void
    {
        $user = User::factory()->create();
        $input = ['mobile' => $user->mobile, 'operation_id' => (string) Str::uuid()];
        $this->post(route('password.recover'), $input);
        $this->post(route('verification.send'), $input)->assertSessionHasErrors('operation_id');
        $this->travel(61)->seconds();
        $this->post(route('verification.send'), ['operation_id' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post(route('password.recover'), $input)->assertSessionHasNoErrors();
        $this->post(route('verification.verify'), ['code' => SmsOutbox::orderByDesc('challenge_id')->firstOrFail()->code])->assertRedirectToRoute('password.reset');
        $this->post(route('password.recover'), $input);
        $this->get(route('password.reset'))->assertOk();
        $this->post(route('flow.cancel'), ['restart' => true])->assertRedirectToRoute('password.request');
        $this->get(route('password.reset'))->assertRedirectToRoute('password.request');
        $this->assertDatabaseCount('sms_outbox_messages', 2);
    }
}
