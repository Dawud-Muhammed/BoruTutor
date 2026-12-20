<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\SmsOutbox;
use App\Models\User;
use Database\Factories\UserFactory;
use GuzzleHttp\Exception\NetworkTimeoutException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    private string $subject;

    private string $access;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['inertia.ssr.enabled' => false]);
        $this->subject = Str::random(24);
        $this->access = Str::random(40);
        $this->secret = Str::random(48);
        config(['services.google.client_id' => Str::random(32), 'services.google.client_secret' => $this->secret]);
    }

    private function provider(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => $this->access]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => $this->subject, 'name' => 'Demo Member', 'email' => 'existing@example.test',
            ]),
        ]);
    }

    /** @return array<string,string> */
    private function start(bool $link = false): array
    {
        $response = $this->post(route($link ? 'google.connect' : 'google.start'))->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertSame('accounts.google.com', parse_url($location, PHP_URL_HOST));
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame(config('app.url').'/auth/google/callback', $query['redirect_uri']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertFalse(str_contains($location, $this->secret));

        return $query;
    }

    private function returnFromGoogle(string $state): TestResponse
    {
        return $this->get(route('google.callback', ['state' => $state, 'code' => Str::random(48)]));
    }

    private function registerWithGoogle(): void
    {
        $this->provider();
        Queue::fake();
        User::factory()->create(['email' => 'existing@example.test']);
        $this->returnFromGoogle($this->start()['state'])->assertRedirectToRoute('register');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
        $this->get(route('register'))->assertInertia(fn ($page) => $page
            ->where('googleRegistration.name', 'Demo Member')
            ->has('googleRegistration.ticket')->missing('googleRegistration.hash'));
        $password = UserFactory::password();
        $this->post(route('register.store'), [
            'name' => 'Demo Member', 'mobile' => '0912345678', 'operation_id' => (string) Str::uuid(),
            'password' => $password, 'password_confirmation' => $password,
            'google_ticket' => session('google.registration.ticket'),
        ])->assertSessionHasNoErrors()->assertRedirectToRoute('verification.notice');
        $this->assertGuest();
        $this->assertSame(0, User::whereNotNull('google_id_hash')->count());
    }

    public function test_disabled_credentials_and_inertia_redirect(): void
    {
        $this->post(route('google.start'), [], ['X-Inertia' => 'true'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location');
        config(['services.google.client_secret' => null]);
        $this->get(route('login'))->assertInertia(fn ($page) => $page->where('googleEnabled', false));
        $this->post(route('google.start'))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_verified_member_signs_in_by_subject_and_callback_is_single_use(): void
    {
        $this->provider();
        $member = User::factory()->create(['google_id_hash' => hash('sha256', $this->subject)]);
        $query = $this->start();
        $before = session()->getId();
        $this->returnFromGoogle($query['state'])->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($member);
        $this->assertTrue($before !== session()->getId());
        $this->assertFalse(str_contains(session()->previousUrl(), 'code='));
        Http::assertSent(fn (Request $r) => $r->url() === 'https://oauth2.googleapis.com/token'
            && $r['client_secret'] === $this->secret && $r['redirect_uri'] === $query['redirect_uri']
            && rtrim(strtr(base64_encode(hash('sha256', $r['code_verifier'], true)), '+/', '-_'), '=') === $query['code_challenge']);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://openidconnect.googleapis.com/v1/userinfo'
            && $r->hasHeader('Authorization', 'Bearer '.$this->access));
        $page = $this->get(route('dashboard'))->assertOk();
        $stored = serialize(session()->all()).DB::table('security_events')->get()->toJson().$page->getContent();
        foreach ([$this->access, $this->secret, $this->subject, $member->google_id_hash] as $private) {
            $this->assertFalse(str_contains($stored, $private));
        }
        $this->post(route('logout'));
        $this->returnFromGoogle($query['state'])->assertSessionHasErrors('google');
        Http::assertSentCount(2);
    }

    public function test_new_google_account_does_not_match_contact_email_and_needs_mobile_proof_even_after_resend(): void
    {
        $this->registerWithGoogle();
        $this->travel(61)->seconds();
        $this->post(route('verification.send'), ['operation_id' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $code = SmsOutbox::orderByDesc('challenge_id')->firstOrFail()->code;
        $this->post(route('verification.verify'), ['code' => $code])->assertRedirectToRoute('dashboard');
        $member = User::where('mobile', '+251912345678')->sole();
        $this->assertAuthenticatedAs($member);
        $this->assertTrue($member->isEligible());
        $this->assertSame('member', $member->category->value);
        $this->assertTrue(hash_equals(hash('sha256', $this->subject), $member->google_id_hash));
        $this->assertNull(User::where('email', 'existing@example.test')->sole()->google_id_hash);
    }

    public function test_cancelling_pending_google_signup_removes_the_link_from_existing_mobile_verification(): void
    {
        $this->registerWithGoogle();
        $this->post(route('google.cancel'))->assertRedirectToRoute('register');
        $this->post(route('verification.verify'), ['code' => SmsOutbox::sole()->code])->assertRedirectToRoute('dashboard');
        $this->assertSame(0, User::whereNotNull('google_id_hash')->count());
    }

    public function test_fake_registration_ticket_and_forged_google_identity_are_refused(): void
    {
        $password = UserFactory::password();
        $data = ['name' => 'Demo Member', 'mobile' => '0912345678', 'operation_id' => (string) Str::uuid(),
            'password' => $password, 'password_confirmation' => $password];
        $this->post(route('register.store'), $data + ['google_ticket' => (string) Str::uuid()])->assertSessionHasErrors('google');
        $this->post(route('register.store'), $data + ['google_id_hash' => hash('sha256', $this->subject)])->assertSessionHasErrors();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_two_factor_and_suspension_are_enforced(): void
    {
        $this->provider();
        $member = User::factory()->withTwoFactor()->create(['google_id_hash' => hash('sha256', $this->subject)]);
        $this->returnFromGoogle($this->start()['state'])->assertRedirectToRoute('two-factor.login');
        $this->assertGuest();
        $this->post(route('two-factor.login.store'), ['recovery_code' => $member->recoveryCodes()[0]])->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($member);
        $this->post(route('logout'));
        $member->suspended_at = now();
        $member->save();
        $this->returnFromGoogle($this->start()['state'])->assertSessionHasErrors('google');
        $this->assertGuest();
    }

    public function test_connect_and_disconnect_require_recent_proof_and_do_not_transfer_an_identity(): void
    {
        $this->provider();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($user)->post(route('google.connect'))->assertRedirectToRoute('password.confirm');
        $this->delete(route('google.disconnect'))->assertRedirectToRoute('password.confirm');
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->returnFromGoogle($this->start(true)['state'])->assertRedirectToRoute('security.edit')->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->google_id_hash === hash('sha256', $this->subject));
        $this->actingAs($other);
        $this->returnFromGoogle($this->start(true)['state'])->assertSessionHasErrors('google');
        $this->assertNull($other->fresh()->google_id_hash);
        $this->actingAs($user)->delete(route('google.disconnect'))->assertRedirectToRoute('security.edit');
        $this->assertNull($user->refresh()->google_id_hash);
        $this->assertSame(1, $user->session_version);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_linking_is_bound_to_the_member_and_still_requires_recent_confirmation_on_return(): void
    {
        config(['auth.password_timeout' => 120]);
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $state = $this->start(true)['state'];
        $this->actingAs($other);
        $this->returnFromGoogle($state)->assertRedirectToRoute('security.edit')->assertSessionHasErrors('google');

        $this->actingAs($owner);
        $state = $this->start(true)['state'];
        $this->travel(121)->seconds();
        $this->returnFromGoogle($state)->assertSessionHasErrors('google');
        Http::assertNothingSent();
        $this->assertSame(0, User::whereNotNull('google_id_hash')->count());
    }

    public function test_mismatched_expired_and_cancelled_authorizations_make_no_provider_request(): void
    {
        $expired = $this->start()['state'];
        $this->travel(11)->minutes();
        $this->returnFromGoogle($expired)->assertSessionHasErrors('google');
        $valid = $this->start()['state'];
        $this->returnFromGoogle(Str::random(64))->assertSessionHasErrors('google');
        $this->withUnencryptedCookie('locale', 'am')->get(route('google.callback', ['state' => $valid, 'error' => 'access_denied']))
            ->assertRedirectToRoute('login')->assertSessionHasErrors(['google' => __('google.cancelled', [], 'am')]);
        $this->returnFromGoogle($valid)->assertSessionHasErrors('google');
        Http::assertNothingSent();
        $this->assertGuest();
    }

    public function test_google_recovers_from_connection_refusals_before_sending_the_request(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()->pushFailedConnection()->push(['access_token' => $this->access]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::sequence()->pushFailedConnection()->push(['sub' => $this->subject]),
        ]);
        $member = User::factory()->create(['google_id_hash' => hash('sha256', $this->subject)]);

        $this->returnFromGoogle($this->start()['state'])->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($member);
        Http::assertSentCount(4);
    }

    public function test_google_stops_after_two_connection_retries_and_consumes_the_state(): void
    {
        Http::fake(['https://oauth2.googleapis.com/token' => Http::failedConnection()]);
        $state = $this->start()['state'];

        $this->returnFromGoogle($state)->assertSessionHasErrors(['google' => __('google.failed')]);
        $this->returnFromGoogle($state)->assertSessionHasErrors(['google' => __('google.expired')]);
        Http::assertSentCount(3);
        $this->assertGuest();
    }

    public function test_google_never_replays_a_code_after_a_response_timeout(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => static function (Request $request): never {
                throw new NetworkTimeoutException('Timed out waiting for response headers', $request->toPsrRequest());
            },
        ]);

        $this->returnFromGoogle($this->start()['state'])->assertSessionHasErrors(['google' => __('google.failed')]);
        Http::assertSentCount(1);
        $this->assertGuest();
    }

    public function test_provider_failure_and_missing_subject_do_not_authenticate(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()->pushStatus(503)->push(['access_token' => $this->access]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['name' => 'Demo Member']),
        ]);
        foreach ([1, 2] as $attempt) {
            $this->returnFromGoogle($this->start()['state'])->assertRedirectToRoute('login')->assertSessionHasErrors('google');
            $this->assertGuest();
        }
        Http::assertSentCount(3);
        $this->assertDatabaseCount('users', 0);
    }
}
