<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AuthChallenge;
use App\Models\SmsOutbox;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

final class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    /** @return array<string,string> */
    private function registration(): array
    {
        $password = ' '.UserFactory::password().' ';

        return ['mobile' => '09 1234 5678', 'operation_id' => (string) Str::uuid(), 'name' => 'ሰላም አበበ', 'password' => $password, 'password_confirmation' => $password];
    }

    public function test_registration_verifies_identity_once_without_leaking_secrets(): void
    {
        $this->get(route('register'))->assertOk();
        $data = $this->registration();
        $response = $this->post(route('register.store'), $data)->assertRedirectToRoute('verification.notice')->assertSessionHasNoErrors();
        $this->assertGuest();
        $user = User::sole();
        $this->assertSame('+251912345678', $user->mobile);
        $this->assertSame($data['name'], $user->name);
        $this->assertNull($user->email);
        $this->assertFalse($user->hasVerifiedMobile());
        $this->assertTrue(Hash::check($data['password'], $user->password));
        $outbox = SmsOutbox::sole();
        $code = $outbox->code;
        $this->assertSame($response->headers->get('X-Request-ID'), $outbox->request_id);
        $this->assertFalse(str_contains((string) DB::table('sms_outbox_messages')->value('code'), $code));
        $this->assertStringNotContainsString($code, DB::table('security_events')->get()->toJson());
        $this->get(route('dashboard'))->assertRedirectToRoute('login');
        $this->get(route('verification.notice'), ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])->assertOk()->assertDontSee($user->mobile)->assertDontSee($code);
        $this->post(route('verification.verify'), ['code' => $code])->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->refresh()->isEligible());
        $this->get(route('dashboard'))->assertOk()->assertDontSee($user->mobile)->assertDontSee($user->password);
        $this->post(route('verification.verify'), ['code' => $code])->assertForbidden();
    }

    public function test_registration_rejects_malformed_privileged_and_weak_input(): void
    {
        $this->post(route('register.store'))->assertSessionHasErrors(['name', 'password', 'mobile', 'operation_id']);
        foreach (['mobile' => '002519', 'password' => 'short', 'password_confirmation' => 'different', 'name' => ['bad'], 'operation_id' => 'bad'] as $key => $bad) {
            $this->post(route('register.store'), [$key => $bad] + $this->registration())->assertSessionHasErrors($key === 'password_confirmation' ? 'password' : $key);
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_injected_role_or_verification_cannot_be_registered(): void
    {
        foreach (['role', 'user_id', 'mobile_verified_at', 'permissions', 'is_admin'] as $field) {
            $this->post(route('register.store'), [$field => 1] + $this->registration())->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_identical_registration_retries_once_and_conflicting_retry_fails(): void
    {
        $this->get(route('register'))->assertSessionHas('flow_key');
        $original = session()->all();
        $data = $this->registration();
        $this->post(route('register.store'), $data)->assertSessionHasNoErrors();
        $this->flushSession();
        $this->withSession($original);
        $this->post(route('register.store'), ['mobile' => '+251912345678'] + $data)->assertSessionHasNoErrors();
        $this->post(route('register.store'), ['name' => 'Other'] + $data)->assertSessionHasErrors('operation_id');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('auth_challenges', 1);
        $this->assertDatabaseCount('sms_outbox_messages', 1);
    }

    public function test_interrupted_registration_replaces_pending_credentials_but_never_a_verified_account(): void
    {
        $old = $this->registration();
        $this->post(route('register.store'), $old)->assertSessionHasNoErrors();
        $priorSession = session()->all();
        $prior = SmsOutbox::sole()->code;
        $this->post(route('flow.cancel'));
        $this->travel(61)->seconds();
        $new = UserFactory::password().'owner';
        $this->post(route('register.store'), ['password' => $new, 'password_confirmation' => $new] + $this->registration())->assertSessionHasNoErrors();
        $this->assertNotNull(AuthChallenge::oldest('id')->first()->invalidated_at);
        $this->post(route('verification.verify'), ['code' => SmsOutbox::orderByDesc('challenge_id')->first()->code])->assertRedirectToRoute('dashboard');
        $this->post(route('logout'));
        $this->withSession($priorSession)->post(route('verification.verify'), ['code' => $prior])->assertSessionHasErrors('code');
        $this->post(route('login.store'), ['mobile' => $old['mobile'], 'password' => $old['password']])->assertSessionHasErrors('mobile');
        $this->assertGuest();
        $this->post(route('register.store'), $this->registration())->assertSessionHasErrors('mobile');
        $this->assertTrue(Hash::check($new, User::sole()->password));
    }

    public function test_resend_observes_cooldown_and_replaces_old_proof(): void
    {
        $this->post(route('register.store'), $this->registration())->assertSessionHasNoErrors();
        $resend = ['operation_id' => (string) Str::uuid()];
        $this->post(route('verification.send'), $resend)->assertSessionHasErrors('code');
        $this->travel(61)->seconds();
        $this->post(route('verification.send'), $resend)->assertRedirectToRoute('verification.notice');
        $this->post(route('verification.send'), $resend)->assertRedirectToRoute('verification.notice');
        $this->assertDatabaseCount('sms_outbox_messages', 2);
        $this->assertNotNull(AuthChallenge::first()->invalidated_at);
    }
}
