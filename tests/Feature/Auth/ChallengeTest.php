<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Actions\Auth\CancelChallenge;
use App\Actions\Auth\ConfirmMobileChange;
use App\Actions\Auth\EnrollLegacyMember;
use App\Actions\Auth\RegisterMember;
use App\Actions\Auth\RequestMobileChange;
use App\Actions\Auth\RequestPasswordRecovery;
use App\Actions\Auth\ResendChallenge;
use App\Actions\Auth\ResetPasswordWithMobileCode;
use App\Actions\Auth\VerifyMobileNumber;
use App\Actions\Auth\VerifyPasswordRecoveryCode;
use App\Data\LegacyCredentials;
use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Support\MobileNumber;
use Closure;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

final class ChallengeTest extends TestCase
{
    use RefreshDatabase;

    private const string MOBILE = '+251911000001';

    private string $flow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->flow = Str::random(64);
        Queue::fake();
    }

    public function test_ethiopian_numbers_have_one_storage_form_and_reject_ambiguous_input(): void
    {
        foreach (['0911000001', '911000001', '0911 000 001', '09 1100 0001', '+251 911-000-001', '00251911000001', '251911000001'] as $number) {
            $this->assertSame(self::MOBILE, MobileNumber::normalize($number));
        }
        $this->assertSame('+251711000001', MobileNumber::normalize('0711000001'));

        foreach (['', '091100000', '09110000012', '0911- 000-001', '+2510911000001', '0911000001x', '0811000001', '+254911000001', '09.11000001', "0911000001\n", '++251911000001'] as $number) {
            $this->assertNull(MobileNumber::normalize($number));
        }
    }

    public function test_registration_retry_returns_only_the_original_challenge_and_conflicting_inputs_fail(): void
    {
        $operation = $this->operation();
        $password = Str::password();
        $register = app(RegisterMember::class);
        $id = $register->execute('አበበ', self::MOBILE, $password, $this->flow, $operation);

        $this->assertSame($id, $register->execute('አበበ', '0911000001', $password, $this->flow, $operation));
        $this->refused(fn () => $register->execute('Other', self::MOBILE, $password, $this->flow, $operation), 'operation_id');
        $this->refused(fn () => $register->execute('አበበ', self::MOBILE, Str::password(), $this->flow, $operation), 'operation_id');
        $this->refused(fn () => $register->execute('አበበ', self::MOBILE, $password, Str::random(64), $operation), 'operation_id');
        $this->refused(fn () => app(RequestPasswordRecovery::class)->execute(self::MOBILE, $this->flow, $operation), 'operation_id');

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('auth_commands', 1);
        $this->assertDatabaseCount('auth_challenges', 1);
        $this->assertDatabaseCount('sms_outbox_messages', 1);
        $this->assertDatabaseHas('users', ['name' => 'አበበ', 'mobile' => self::MOBILE, 'mobile_verified_at' => null]);

        $this->assertNotSame(self::MOBILE, DB::table('auth_challenges')->value('destination'));
        $this->assertFalse(hash_equals($this->code($id), DB::table('sms_outbox_messages')->value('code')));
        $this->assertFalse(hash_equals($this->code($id), DB::table('auth_challenges')->value('code_hash')));
    }

    public function test_rollback_discards_account_and_notification_even_after_issuing_a_challenge(): void
    {
        try {
            DB::transaction(function (): void {
                $this->register();
                $this->assertDatabaseCount('sms_outbox_messages', 1);
                throw new RuntimeException('Simulated interruption');
            });
        } catch (RuntimeException $error) {
            $this->assertSame('Simulated interruption', $error->getMessage());
        }

        foreach (['users', 'auth_commands', 'auth_challenges', 'sms_outbox_messages'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Queue::assertNothingPushed();
    }

    public function test_mobile_verification_is_bound_to_the_flow_purpose_and_current_destination(): void
    {
        $id = $this->register();
        $code = $this->code($id);
        $action = app(VerifyMobileNumber::class);
        $this->refused(fn () => $action->execute($id, Str::random(64), $code));
        $this->refused(fn () => app(VerifyPasswordRecoveryCode::class)->execute($id, $this->flow, $code));
        $user = User::sole();
        $user->mobile = '+251711000003';
        $user->save();
        $this->refused(fn () => $action->execute($id, $this->flow, $code));
        $this->assertFalse($user->refresh()->isEligible());

        $user->mobile = self::MOBILE;
        $user->save();
        $verified = $action->execute($id, $this->flow, $code);
        $this->assertTrue($verified->isEligible());
        $this->assertSame($user->id, $verified->id);
        $this->refused(fn () => $action->execute($id, $this->flow, $code));
        $this->assertDatabaseCount('users', 1);
        $this->assertNull(SmsOutbox::sole()->code);
    }

    public function test_failed_attempts_survive_refusals_and_exhaustion_blocks_even_the_right_code(): void
    {
        config(['mobile.max_attempts' => 2]);
        $id = $this->register();
        $code = $this->code($id);
        $wrong = str_pad((string) (((int) $code + 1) % 1000000), 6, '0', STR_PAD_LEFT);
        $action = app(VerifyMobileNumber::class);
        foreach ([1, 2] as $attempts) {
            $this->refused(fn () => $action->execute($id, $this->flow, $wrong));
            $this->assertDatabaseHas('auth_challenges', ['id' => $id, 'attempts' => $attempts, 'consumed_at' => null]);
        }
        $this->refused(fn () => $action->execute($id, $this->flow, $code));
        $this->assertFalse(User::sole()->isEligible());
    }

    public function test_resending_supersedes_the_old_code_and_applies_cooldown_limit_and_expiry(): void
    {
        config(['mobile.resend_limit' => 1]);
        $id = $this->register();
        $old = $this->code($id);
        $resend = fn (int $id) => app(ResendChallenge::class)->execute($id, ChallengePurpose::Registration, self::MOBILE, $this->flow, $this->operation());
        $this->refused(fn () => $resend($id));
        $this->travel(config('mobile.resend_seconds') + 1)->seconds();
        $next = $resend($id);
        $current = $this->code($next);
        $this->assertDatabaseHas('sms_outbox_messages', ['challenge_id' => $id, 'code' => null, 'status' => 'suppressed']);
        $action = app(VerifyMobileNumber::class);
        $this->refused(fn () => $action->execute($id, $this->flow, $old));
        $this->travel(config('mobile.ttl_minutes') + 1)->minutes();
        $this->refused(fn () => $resend($next));
        $this->refused(fn () => $action->execute($next, $this->flow, $current));
        $this->assertFalse(User::sole()->isEligible());
    }

    public function test_abandoned_signup_requires_fresh_credentials_and_proof_and_never_reclaims_a_verified_member(): void
    {
        $oldPassword = Str::password();
        $register = app(RegisterMember::class);
        $first = $register->execute('Earlier', self::MOBILE, $oldPassword, $this->flow, $this->operation());
        $code = $this->code($first);
        $ownerFlow = Str::random(64);
        $password = Str::password();

        $pending = User::sole();
        DB::table('sessions')->insert(['id' => Str::random(), 'user_id' => $pending->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('passkeys')->insert(['credential_id' => Str::random(), 'user_id' => $pending->id, 'credential' => '{}', 'name' => 'Earlier device']);
        $pending->two_factor_secret = encrypt(Str::random());
        $pending->save();

        $this->refused(fn () => $register->execute('Owner', self::MOBILE, $password, $ownerFlow, $this->operation()), 'mobile');
        $this->assertTrue(Hash::check($oldPassword, $pending->refresh()->password));
        $this->assertDatabaseCount('sms_outbox_messages', 1);
        $this->travel(config('mobile.resend_seconds') + 1)->seconds();
        $second = $register->execute('Owner', '0911000001', $password, $ownerFlow, $this->operation());

        $action = app(VerifyMobileNumber::class);
        $this->refused(fn () => $action->execute($first, $this->flow, $code));
        $this->refused(fn () => $action->execute($second, $this->flow, $this->code($second)));
        $verified = $action->execute($second, $ownerFlow, $this->code($second));
        $this->assertTrue(Hash::check($password, $verified->password));
        $this->assertFalse(Hash::check($oldPassword, $verified->password));
        $this->assertSame('Owner', $verified->name);
        $this->assertDatabaseMissing('sessions', ['user_id' => $pending->id]);
        $this->assertDatabaseMissing('passkeys', ['user_id' => $pending->id]);
        $this->assertNull($verified->two_factor_secret);
        $this->refused(fn () => $this->register(), 'mobile');
        $this->assertTrue(User::sole()->isEligible());
    }

    public function test_cancel_is_session_bound_idempotent_and_cannot_cancel_a_newer_code(): void
    {
        $id = $this->register();
        $cancel = app(CancelChallenge::class);
        $cancel->execute($id, Str::random(64));
        $this->assertNotNull(SmsOutbox::sole()->code);

        $this->travel(config('mobile.resend_seconds') + 1)->seconds();
        $new = app(ResendChallenge::class)->execute($id, ChallengePurpose::Registration, self::MOBILE, $this->flow, $this->operation());
        $cancel->execute($id, $this->flow);
        $code = $this->code($new);
        $cancel->execute($new, $this->flow);
        $cancel->execute($new, $this->flow);

        $this->assertDatabaseHas('sms_outbox_messages', ['challenge_id' => $new, 'code' => null, 'status' => 'suppressed']);
        $this->assertSame(1, DB::table('security_events')->where('event', 'registration.cancelled')->count());
        $this->refused(fn () => app(VerifyMobileNumber::class)->execute($new, $this->flow, $code));
    }

    public function test_cancel_revokes_a_recovery_grant(): void
    {
        $user = User::factory()->create();
        $id = app(RequestPasswordRecovery::class)->execute($user->mobile, $this->flow, $this->operation());
        $grant = app(VerifyPasswordRecoveryCode::class)->execute($id, $this->flow, $this->code($id));
        app(CancelChallenge::class)->execute($id, $this->flow);

        $this->refused(fn () => app(ResetPasswordWithMobileCode::class)->execute($id, $this->flow, $grant, Str::password()), 'password');
        $this->assertNull(AuthChallenge::findOrFail($id)->grant_hash);
        $this->assertTrue(hash_equals($user->password, $user->fresh()->password));
    }

    public function test_enrolment_rechecks_proof_version_and_does_not_accept_a_suspended_user(): void
    {
        $legacy = User::factory()->create(['mobile' => null, 'mobile_verified_at' => null]);
        $enroll = app(EnrollLegacyMember::class);
        $credentials = new LegacyCredentials($legacy->email, UserFactory::password(), null, null);
        $old = $enroll->execute($credentials, self::MOBILE, $this->flow, $this->operation());
        $oldCode = $this->code($old);
        User::whereKey($legacy->id)->increment('session_version');
        $this->refused(fn () => app(VerifyMobileNumber::class)->execute($old, $this->flow, $oldCode));
        $id = $enroll->execute($credentials, self::MOBILE, $this->flow, $this->operation());
        User::whereKey($legacy->id)->update(['suspended_at' => now()]);
        $this->refused(fn () => app(VerifyMobileNumber::class)->execute($id, $this->flow, $this->code($id)));
        $this->assertNull($legacy->refresh()->mobile);
    }

    public function test_a_recovery_grant_is_flow_bound_single_use_and_expires(): void
    {
        $user = User::factory()->create();
        $request = app(RequestPasswordRecovery::class);
        $verify = app(VerifyPasswordRecoveryCode::class);
        $reset = app(ResetPasswordWithMobileCode::class);

        $id = $request->execute($user->mobile, $this->flow, $this->operation());
        $code = $this->code($id);
        $this->refused(fn () => app(VerifyMobileNumber::class)->execute($id, $this->flow, $code));
        $this->refused(fn () => $verify->execute($id, Str::random(64), $code));
        $grant = $verify->execute($id, $this->flow, $code);
        $this->refused(fn () => $verify->execute($id, $this->flow, $code));
        $this->refused(fn () => $reset->execute($id, Str::random(64), $grant, Str::password()), 'password');
        $this->refused(fn () => $reset->execute($id, $this->flow, Str::random(64), Str::password()), 'password');
        $this->travel(config('mobile.grant_minutes') + 1)->minutes();
        $this->refused(fn () => $reset->execute($id, $this->flow, $grant, Str::password()), 'password');
        $this->assertTrue(hash_equals($user->password, $user->fresh()->password));

        $next = $request->execute($user->mobile, $this->flow, $this->operation());
        $newGrant = $verify->execute($next, $this->flow, $this->code($next));
        $password = Str::password();
        $reset->execute($next, $this->flow, $newGrant, $password);
        $this->refused(fn () => $reset->execute($next, $this->flow, $newGrant, Str::password()), 'password');
        $this->assertTrue(Hash::check($password, $user->refresh()->password));
        $this->assertNull(AuthChallenge::findOrFail($next)->grant_hash);
    }

    public function test_expired_and_unknown_recovery_attempts_have_the_same_error(): void
    {
        $user = User::factory()->create();
        $id = app(RequestPasswordRecovery::class)->execute($user->mobile, $this->flow, $this->operation());
        $code = $this->code($id);
        $this->travel(config('mobile.ttl_minutes') + 1)->minutes();
        $verify = app(VerifyPasswordRecoveryCode::class);

        $this->assertSame(
            $this->refused(fn () => $verify->execute($id, $this->flow, $code)),
            $this->refused(fn () => $verify->execute(null, $this->flow, $code)),
        );
    }

    public function test_a_change_requires_the_right_member_and_does_not_replace_an_identity_if_expired_or_taken(): void
    {
        [$owner, $other] = User::factory(2)->create();
        $original = $owner->mobile;
        $request = app(RequestMobileChange::class);
        $confirm = app(ConfirmMobileChange::class);
        $session = Str::random(40);
        $id = $request->execute($owner, self::MOBILE, $this->flow, $this->operation());
        $code = $this->code($id);
        $this->refused(fn () => $confirm->execute($other, $id, $this->flow, $code, $session));
        $this->refused(fn () => $confirm->execute($owner, $id, $this->flow, 'invalid', $session));
        $this->travel(config('mobile.ttl_minutes') + 1)->minutes();
        $this->refused(fn () => $confirm->execute($owner, $id, $this->flow, $code, $session));

        $next = $request->execute($owner, self::MOBILE, $this->flow, $this->operation());
        $other->mobile = self::MOBILE;
        $other->save();
        $this->refused(fn () => $confirm->execute($owner, $next, $this->flow, $this->code($next), $session));

        $this->assertSame($original, $owner->refresh()->mobile);
        $this->assertTrue($owner->isEligible());
        $this->assertNull(AuthChallenge::findOrFail($next)->consumed_at);
    }

    public function test_a_pending_registration_cannot_block_a_proven_number_change(): void
    {
        $old = $this->register();
        $oldCode = $this->code($old);
        $user = User::factory()->create();
        $id = app(RequestMobileChange::class)->execute($user, self::MOBILE, $this->flow, $this->operation());
        $verified = app(ConfirmMobileChange::class)->execute($user, $id, $this->flow, $this->code($id), Str::random(40));
        $this->assertSame(self::MOBILE, $verified->mobile);
        $this->assertTrue($verified->isEligible());
        $this->refused(fn () => app(VerifyMobileNumber::class)->execute($old, $this->flow, $oldCode));
        $this->assertSame($user->id, User::where('mobile', self::MOBILE)->sole()->id);
    }

    private function register(): int
    {
        return app(RegisterMember::class)->execute('Fictional', self::MOBILE, Str::password(), $this->flow, $this->operation());
    }

    private function code(int $id): string
    {
        return SmsOutbox::where('challenge_id', $id)->firstOrFail()->code;
    }

    private function operation(): string
    {
        return (string) Str::uuid();
    }

    /** @return array<string, array<int,string>> */
    private function refused(Closure $command, string $field = 'code'): array
    {
        try {
            $command();
            $this->fail('An invalid challenge operation was accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($field, $error->errors());

            return $error->errors();
        }
    }
}
