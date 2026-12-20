<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Actions\Access\BootstrapPlatformOwner;
use App\Actions\Access\ManageStaff;
use App\Actions\Access\StaffInvitation;
use App\Actions\Auth\ConnectGoogleAccount;
use App\Actions\Auth\DeleteMemberAccount;
use App\Actions\Auth\RegisterMember;
use App\Contracts\SmsSender;
use App\Enums\AccountCategory;
use App\Models\AuthChallenge;
use App\Models\SmsOutbox;
use App\Models\User;
use Closure;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Passkeys;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

final class PrivilegedIdentityTest extends TestCase
{
    use RefreshDatabase;

    private const MOBILE = '+251911000006';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function owner(): User
    {
        return User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
    }

    private function invite(User $owner): User
    {
        return app(ManageStaff::class)->invite($owner, 'Demo Staff', self::MOBILE, 'team');
    }

    private function refuses(Closure $action, string $field): void
    {
        try {
            $action();
            $this->fail('Unacceptable operation succeeded');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($field, $error->errors());
        }
    }

    private function forbidden(Closure $action): void
    {
        try {
            $action();
            $this->fail('Unauthorized operation succeeded');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_privileged_fixture_commands_are_absent_from_the_application(): void
    {
        $commands = Artisan::all();
        $this->assertArrayNotHasKey('borututor:access-demo', $commands);
        $this->assertArrayNotHasKey('borututor:credentials', $commands);
        $this->assertArrayNotHasKey('borututor:fixture', $commands);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_public_inputs_and_mass_assignment_cannot_choose_a_privileged_category(): void
    {
        $data = ['name' => 'Demo', 'mobile' => self::MOBILE, 'password' => UserFactory::password(),
            'password_confirmation' => UserFactory::password(), 'operation_id' => (string) Str::uuid()];
        foreach (['owner', 'staff'] as $category) {
            $this->post(route('register.store'), $data + ['category' => $category])->assertSessionHasErrors('mobile');
            $this->post(route('register.store'), $data + ['account_category' => $category])->assertSessionHasErrors('mobile');
        }
        $this->assertDatabaseCount('users', 0);
        $this->post(route('register.store'), $data)->assertRedirectToRoute('verification.notice');
        $user = User::sole();
        $this->assertSame(AccountCategory::Member, $user->category);
        $user->fill(['category' => 'owner', 'access_version' => 10, 'mobile_verified_at' => now()])->save();
        $this->assertSame(AccountCategory::Member, $user->refresh()->category);
        $this->assertSame(0, $user->access_version);
        $this->assertFalse($user->isEligible());
        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::table('users')->where('id', $user->id)->update(['category' => 'tutor']));
    }

    public function test_bootstrap_requires_interaction_a_new_mobile_a_strong_password_and_delivery_proof(): void
    {
        $this->artisan('borututor:bootstrap-owner', ['--no-interaction' => true])->assertFailed();
        $sender = $this->capture();
        $bootstrap = app(BootstrapPlatformOwner::class);
        $member = User::factory()->create();
        $password = UserFactory::password();
        $this->refuses(fn () => $bootstrap->execute('Demo Owner', $member->mobile, $password, $password, fn () => 'invalid'), 'mobile');
        $this->refuses(fn () => $bootstrap->execute('Demo Owner', self::MOBILE, 'weak', 'weak', fn () => 'invalid'), 'password');
        $this->assertSame(0, $sender->sent);
        $this->refuses(fn () => $bootstrap->execute('Demo Owner', self::MOBILE, $password, $password, fn () => 'invalid'), 'code');
        $this->refuses(fn () => $bootstrap->execute('Demo Owner', self::MOBILE, $password, $password, function () use ($sender) {
            $this->travel(11)->minutes();

            return $sender->code;
        }), 'code');
        $this->assertSame(2, $sender->sent);
        $this->assertDatabaseCount('users', 1);
        $this->assertSame(AccountCategory::Member, $member->refresh()->category);
    }

    public function test_overlapping_owner_commands_recheck_under_lock_and_retry_is_a_no_op(): void
    {
        $sender = $this->capture();
        $bootstrap = app(BootstrapPlatformOwner::class);
        $password = UserFactory::password();
        $result = $bootstrap->execute('Earlier request', self::MOBILE, $password, $password, function () use ($sender, $bootstrap, $password) {
            $firstCode = $sender->code;
            $created = $bootstrap->execute('Later request', '+251911000007', $password, $password, fn () => $sender->code);
            $this->assertTrue($created->hasVerifiedMobile());
            $this->assertFalse($created->privilegedReady());

            return $firstCode;
        });
        $this->assertNull($result);
        $this->artisan('borututor:bootstrap-owner')->expectsOutput(__('privilege.ownerExists'))->assertSuccessful();
        $this->assertSame(2, $sender->sent);
        $owner = User::sole();
        $this->assertSame(AccountCategory::Owner, $owner->category);
        $this->assertTrue(Hash::check($password, $owner->password));
        $this->assertDatabaseHas('access_events', ['action' => 'owner.bootstrap', 'reference' => (string) $owner->id, 'outcome' => 'success']);
    }

    public function test_pending_invitation_cannot_be_reclaimed_by_registration_or_another_owner_request(): void
    {
        $owner = $this->owner();
        $staff = $this->invite($owner);
        $this->refuses(fn () => $this->invite($owner), 'mobile');
        $this->refuses(fn () => app(ManageStaff::class)->invite($owner, 'Other', $owner->mobile, 'team'), 'mobile');
        $this->refuses(fn () => app(RegisterMember::class)->execute('Other', self::MOBILE, UserFactory::password(), Str::random(64), (string) Str::uuid()), 'mobile');
        $this->assertSame('pending', $staff->refresh()->staffStatus());
        $this->assertFalse($staff->isEligible());
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('auth_challenges', 1);
    }

    public function test_invitation_is_recipient_bound_limited_and_expires(): void
    {
        config(['mobile.max_attempts' => 2, 'mobile.invitation_minutes' => 1]);
        $owner = $this->owner();
        $staff = $this->invite($owner);
        $accept = app(StaffInvitation::class);
        $password = UserFactory::password();
        $code = SmsOutbox::sole()->code;
        $this->assertSame(32, strlen($code));
        $this->refuses(fn () => $accept->accept($owner->mobile, $code, $password, $password), 'code');
        $this->assertSame(0, AuthChallenge::sole()->attempts);
        $this->refuses(fn () => $accept->accept(self::MOBILE, $code, 'weak', 'weak'), 'password');
        foreach ([Str::random(32), Str::random(32), $code] as $attempt) {
            $this->refuses(fn () => $accept->accept(self::MOBILE, $attempt, $password, $password), 'code');
        }
        $this->assertSame(2, AuthChallenge::sole()->attempts);
        $this->assertNull(SmsOutbox::sole()->code);
        $change = fn () => app(ManageStaff::class)->change($owner, $staff->id, 0, 'resend', 'security');
        $this->refuses($change, 'form');
        $this->travel(61)->seconds();
        $change();
        $newCode = SmsOutbox::whereNotNull('code')->sole()->code;
        $this->travel(61)->seconds();
        $this->refuses(fn () => $accept->accept(self::MOBILE, $newCode, $password, $password), 'code');
        $this->assertFalse($staff->refresh()->isEligible());
    }

    public function test_resend_destroys_old_credential_and_redeems_once_without_logging_secrets(): void
    {
        $owner = $this->owner();
        $staff = $this->invite($owner);
        $password = UserFactory::password();
        $old = SmsOutbox::sole()->code;
        $this->travel(61)->seconds();
        app(ManageStaff::class)->change($owner, $staff->id, 0, 'resend', 'security');
        $new = SmsOutbox::whereNotNull('code')->sole()->code;
        $this->assertFalse(hash_equals($old, $new));
        $form = ['mobile' => self::MOBILE, 'password' => $password, 'password_confirmation' => $password];
        $this->get(route('invitation.show'))->assertOk();
        $this->post(route('invitation.accept'), $form + ['code' => $old])->assertSessionHasErrors('code');
        $this->post(route('invitation.accept'), $form + ['code' => $new])->assertRedirectToRoute('login')->assertSessionHasNoErrors();
        $this->assertGuest();
        $staff->refresh();
        $this->assertTrue(Hash::check($password, $staff->password));
        $this->assertSame('enrolling', $staff->staffStatus());
        $this->assertFalse($staff->privilegedReady());
        $this->post(route('invitation.accept'), $form + ['code' => $new])->assertSessionHasErrors('code');
        $this->assertDatabaseHas('access_events', ['actor_id' => $owner->id, 'action' => 'staff.invite', 'reference' => (string) $staff->id]);
        $this->assertDatabaseHas('access_events', ['actor_id' => $staff->id, 'action' => 'staff.accept', 'outcome' => 'success']);
        $this->assertDatabaseHas('access_events', ['action' => 'staff.accept', 'outcome' => 'denied']);
        $audit = DB::table('access_events')->get()->toJson().DB::table('security_events')->get()->toJson().serialize(session()->all());
        foreach ([$old, $new, self::MOBILE, $password, $staff->password] as $sensitive) {
            $this->assertFalse(str_contains($audit, $sensitive));
        }
    }

    public function test_invitation_cancellation_is_permanent_and_releases_the_number(): void
    {
        $owner = $this->owner();
        $staff = $this->invite($owner);
        $code = SmsOutbox::sole()->code;
        $manage = app(ManageStaff::class);
        $manage->change($owner, $staff->id, 0, 'cancel', 'correction');
        $staff->refresh();
        $this->assertSame('cancelled', $staff->staffStatus());
        $this->assertNull($staff->mobile);
        $this->assertNull(SmsOutbox::sole()->code);
        $this->refuses(fn () => $manage->change($owner, $staff->id, $staff->access_version, 'reactivate', 'other'), 'form');
        $replacement = $this->invite($owner);
        $this->assertFalse($staff->is($replacement));
        $this->refuses(fn () => app(StaffInvitation::class)->accept(self::MOBILE, $code, UserFactory::password(), UserFactory::password()), 'code');
        $this->assertSame('pending', $replacement->refresh()->staffStatus());
    }

    public function test_staff_cannot_administer_access_and_suspension_kills_both_session_and_pending_factor(): void
    {
        $owner = $this->owner();
        $staff = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Staff]);
        $manage = app(ManageStaff::class);
        $this->forbidden(fn () => $this->invite($staff));
        $this->forbidden(fn () => $this->invite(User::factory()->create()));
        $this->forbidden(fn () => $manage->change($staff, $staff->id, 0, 'suspend', 'other'));
        DB::table('sessions')->insert(['id' => Str::random(), 'user_id' => $staff->id, 'payload' => '', 'last_activity' => time()]);
        $login = ['mobile' => $staff->mobile, 'password' => UserFactory::password(), 'remember' => '1'];
        $this->post(route('login.store'), $login)->assertRedirectToRoute('two-factor.login')->assertSessionHas('login.remember', false);
        $manage->change($owner, $staff->id, 0, 'suspend', 'security');
        $this->assertDatabaseMissing('sessions', ['user_id' => $staff->id]);
        $this->assertSame('suspended', $staff->fresh()->staffStatus());
        $this->assertFalse($staff->fresh()->privilegedReady());
        $this->post(route('login.store'), $login)->assertSessionHasErrors('mobile');
        $this->refuses(fn () => $manage->change($owner, $staff->id, 0, 'reactivate', 'team'), 'form');
        $manage->change($owner, $staff->id, 1, 'reactivate', 'team');
        $this->assertSame('active', $staff->fresh()->staffStatus());
        $this->post(route('two-factor.login.store'), ['recovery_code' => $staff->recoveryCodes()[0]])->assertRedirectToRoute('login');
        $this->assertGuest();
        $this->actingAs($staff->fresh())->withSession(['member_version' => 0])->get(route('dashboard'))->assertRedirectToRoute('login');
        $this->assertGuest();
        $this->assertDatabaseHas('access_events', ['action' => 'staff.suspend', 'actor_id' => $owner->id]);
        $this->assertDatabaseHas('access_events', ['action' => 'staff.reactivate', 'actor_id' => $owner->id]);
    }

    public function test_disabling_fortify_cannot_turn_privileged_login_into_a_password_only_flow(): void
    {
        $owner = $this->owner();
        config(['fortify.features' => []]);

        $this->post(route('login.store'), ['mobile' => $owner->mobile, 'password' => UserFactory::password()])->assertSessionHasErrors('mobile');
        $this->assertGuest();
    }

    public function test_privileged_login_requires_enrollment_rotates_sessions_and_blocks_optional_sign_in_paths(): void
    {
        $owner = User::factory()->create(['category' => AccountCategory::Owner]);
        $this->post(route('login.store'), ['mobile' => $owner->mobile, 'password' => UserFactory::password()])->assertRedirectToRoute('dashboard');
        $this->get(route('dashboard'))->assertRedirectToRoute('security.edit');
        $this->get('/owner/staff')->assertForbidden();
        $this->get(route('security.edit'))->assertOk()->assertInertia(fn ($page) => $page->where('canManagePasskeys', false)->where('googleEnabled', false));
        $this->postJson(route('two-factor.enable'))->assertSuccessful();
        $this->getJson(route('two-factor.qr-code'))->assertSuccessful();
        $before = $owner->refresh()->session_version;
        $this->assertGreaterThan(0, $before);
        $totp = app(Google2FA::class)->getCurrentOtp(decrypt($owner->two_factor_secret));
        $this->postJson(route('two-factor.confirm'), ['code' => $totp])->assertSuccessful();
        $this->assertTrue($owner->refresh()->privilegedReady());
        $this->assertGreaterThan($before, $owner->session_version);
        $this->get('/owner/staff')->assertOk();
        $this->assertDatabaseHas('access_events', ['action' => 'owner.enrolled', 'actor_id' => $owner->id]);
        $this->postJson(route('two-factor.enable'), ['force' => true])->assertForbidden();
        $this->getJson(route('two-factor.qr-code'))->assertForbidden();
        $this->getJson(route('two-factor.secret-key'))->assertForbidden();
        $this->deleteJson(route('two-factor.disable'))->assertForbidden();
        $this->deleteJson(route('profile.destroy'), ['password' => UserFactory::password()])->assertForbidden();
        $this->postJson(route('google.connect'))->assertForbidden();
        $this->getJson(route('passkey.registration-options'))->assertForbidden();
        $this->postJson(route('mobile.store'))->assertForbidden();
        $this->forbidden(fn () => app(DeleteMemberAccount::class)->execute($owner));
        $this->forbidden(fn () => app(ConnectGoogleAccount::class)->execute($owner, hash('sha256', Str::random())));
        $key = $owner->passkeys()->create(['name' => 'Demo', 'credential_id' => Str::random(), 'credential' => []]);
        $this->assertFalse(Passkeys::allowsLogin(request(), $key));
        $this->travel(16)->minutes();
        $this->get('/owner/staff')->assertRedirectToRoute('password.confirm');
        $this->postJson('/owner/staff')->assertStatus(423);
        $this->assertTrue($owner->refresh()->privilegedReady());
    }

    public function test_password_recovery_for_privileged_accounts_requires_sms_and_one_unused_backup_code(): void
    {
        $owner = $this->owner();
        $this->post(route('password.recover'), ['mobile' => $owner->mobile, 'operation_id' => (string) Str::uuid()])->assertRedirectToRoute('verification.notice');
        $this->post(route('verification.verify'), ['code' => SmsOutbox::sole()->code])->assertRedirectToRoute('password.reset');
        $this->get(route('password.reset'))->assertInertia(fn ($page) => $page->where('requiresBackup', true));
        $password = Str::random(20).'aA1!';
        $data = ['password' => $password, 'password_confirmation' => $password];
        $this->post(route('password.update'), $data)->assertSessionHasErrors('recovery_code');
        $this->post(route('password.update'), $data + ['recovery_code' => Str::random(20)])->assertSessionHasErrors('recovery_code');
        $this->assertSame($owner->password, $owner->fresh()->password);
        $backup = $owner->recoveryCodes()[0];
        $this->post(route('password.update'), $data + ['recovery_code' => $backup])->assertRedirectToRoute('login');
        $this->assertGuest();
        $this->assertNotContains($backup, $owner->refresh()->recoveryCodes());
        $this->assertTrue(Hash::check($password, $owner->password));
        $this->assertTrue($owner->privilegedReady());
    }

    private function capture(): BootstrapInbox
    {
        $sender = new BootstrapInbox;
        $this->app->instance(SmsSender::class, $sender);

        return $sender;
    }
}
