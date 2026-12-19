<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Actions\Auth\ConfirmMobileChange;
use App\Actions\Auth\RegisterMember;
use App\Actions\Auth\RequestMobileChange;
use App\Actions\Auth\RequestPasswordRecovery;
use App\Actions\Auth\ResetPasswordWithMobileCode;
use App\Actions\Auth\VerifyMobileNumber;
use App\Actions\Auth\VerifyPasswordRecoveryCode;
use App\Models\SmsOutbox;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;
use Throwable;

final class ConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    // Both connections need committed fixtures. The next test must start with a clean schema.
    protected array $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();
        RefreshDatabaseState::$migrated = false;
        Queue::fake();
    }

    public function test_equivalent_registrations_create_exactly_one_identity(): void
    {
        $this->race(
            fn () => app(RegisterMember::class)->execute('One', '0911000001', Str::password(), Str::random(64), (string) Str::uuid()),
            fn () => app(RegisterMember::class)->execute('Two', '+251911000001', Str::password(), Str::random(64), (string) Str::uuid()),
            'mobile',
        );

        $this->assertSame('+251911000001', User::sole()->mobile);
        $this->assertDatabaseCount('auth_challenges', 1);
        $this->assertDatabaseCount('sms_outbox_messages', 1);
    }

    public function test_verification_code_is_consumed_by_exactly_one_connection(): void
    {
        $flow = Str::random(64);
        $id = app(RegisterMember::class)->execute('One', '0911000001', Str::password(), $flow, (string) Str::uuid());
        $code = SmsOutbox::sole()->code;
        $verify = fn () => app(VerifyMobileNumber::class)->execute($id, $flow, $code);

        $this->race($verify, $verify, 'code');
        $this->assertTrue(User::sole()->isEligible());
        $this->assertSame(1, DB::table('security_events')->where('event', 'registration.verified')->count());
    }

    public function test_both_the_recovery_code_and_the_reset_grant_have_one_winner(): void
    {
        $user = User::factory()->create();
        $flow = Str::random(64);
        $id = app(RequestPasswordRecovery::class)->execute($user->mobile, $flow, (string) Str::uuid());
        $code = SmsOutbox::sole()->code;
        $verify = fn () => app(VerifyPasswordRecoveryCode::class)->execute($id, $flow, $code);
        $grant = $this->race($verify, $verify, 'code');

        $password = Str::password();
        $this->race(
            fn () => app(ResetPasswordWithMobileCode::class)->execute($id, $flow, $grant, $password),
            fn () => app(ResetPasswordWithMobileCode::class)->execute($id, $flow, $grant, Str::password()),
            'password',
        );
        $this->assertTrue(Hash::check($password, $user->refresh()->password));
        $this->assertSame(1, DB::table('security_events')->where('event', 'recovery.completed')->count());
    }

    public function test_replacement_conflict_preserves_the_losing_members_verified_number(): void
    {
        [$first, $second] = User::factory(2)->create();
        $original = $second->mobile;
        $mobile = '+251711000002';
        $flowA = Str::random(64);
        $flowB = Str::random(64);
        $request = app(RequestMobileChange::class);
        $a = $request->execute($first, $mobile, $flowA, (string) Str::uuid());
        $b = $request->execute($second, $mobile, $flowB, (string) Str::uuid());
        $codeA = SmsOutbox::where('challenge_id', $a)->sole()->code;
        $codeB = SmsOutbox::where('challenge_id', $b)->sole()->code;
        $this->race(
            fn () => app(ConfirmMobileChange::class)->execute($first, $a, $flowA, $codeA, Str::random(40)),
            fn () => app(ConfirmMobileChange::class)->execute($second, $b, $flowB, $codeB, Str::random(40)),
            'code',
        );

        $this->assertSame($mobile, $first->refresh()->mobile);
        $this->assertSame($original, $second->refresh()->mobile);
        $this->assertTrue($second->isEligible());
    }

    /**
     * Keep the first transaction open until PostgreSQL reports that it blocks
     * the competing request. This proves overlap without a timing assumption.
     */
    private function race(Closure $first, Closure $second, string $refusalField): mixed
    {
        DB::purge();
        [$parent, $child] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        $pid = pcntl_fork();
        if ($pid === -1) {
            throw new RuntimeException('Could not start a competing request.');
        }
        if ($pid === 0) {
            fclose($parent);
            stream_set_timeout($child, 10);
            try {
                fwrite($child, $this->backendId()."\n");
                if (fgets($child) === "start\n") {
                    $second();
                    fwrite($child, "accepted\n");
                }
            } catch (ValidationException $error) {
                fwrite($child, array_key_first($error->errors())."\n");
            } catch (Throwable $error) {
                fwrite($child, $error::class."\n");
            }
            fclose($child);
            exit(0);
        }

        fclose($child);
        stream_set_timeout($parent, 10);

        try {
            $other = (int) fgets($parent);
            $this->assertGreaterThan(0, $other);
            $this->assertNotSame($this->backendId(), $other);
            $result = DB::transaction(function () use ($first, $parent, $other) {
                $result = $first();
                fwrite($parent, "start\n");
                $deadline = microtime(true) + 5;
                while (! DB::scalar('select pg_backend_pid() = any(pg_blocking_pids(?))', [$other])) {
                    if (microtime(true) >= $deadline) {
                        $this->fail('The second request did not wait on the first database transaction.');
                    }
                    usleep(10000);
                }

                return $result;
            });

            $this->assertSame($refusalField."\n", fgets($parent));

            return $result;
        } finally {
            fclose($parent);
            pcntl_waitpid($pid, $status);
        }
    }

    private function backendId(): int
    {
        $id = DB::scalar("select pg_backend_pid() where current_database() = 'borututor_test' and current_user = 'borututor_test'");
        if (! is_int($id)) {
            throw new RuntimeException('Unsafe race-test database.');
        }

        return $id;
    }
}
