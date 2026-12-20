<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\AiFailure;
use App\Services\Ai\UsageLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class VerificationConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected array $connectionsToTransact = [];

    public function test_concurrent_verification_requests_cannot_spend_the_last_reservation_twice(): void
    {
        RefreshDatabaseState::$migrated = false;
        Http::preventStrayRequests();
        $this->app->instance('env', 'local');
        config([
            'app.debug' => false, 'ai.fake' => false, 'ai.developer' => true, 'ai.live_tests' => true,
            'ai.live_test_cents' => 1, 'ai.input_rate' => 0.10, 'ai.write_rate' => 0.125, 'ai.output_rate' => 0.50,
            'ai.max_input_tokens' => 16000, 'ai.max_output_tokens' => 700,
        ]);
        $ledger = app(UsageLedger::class);
        // Three unresolved attempts leave 2,950 microdollars for two 2,350-microdollar contenders.
        for ($i = 0; $i < 3; $i++) {
            $ledger->reserve('assistant', str_repeat((string) $i, 64), 'earlier', 'gpt-6-luna');
        }
        DB::purge();
        [$main, $peer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        $pid = pcntl_fork();
        if ($pid === 0) {
            fclose($main);
            stream_set_timeout($peer, 10);
            try {
                fwrite($peer, DB::scalar('select pg_backend_pid()')."\n");
                if (fgets($peer) === "start\n") {
                    $ledger->reserve('translation', str_repeat('b', 64), 'job', 'gpt-6-luna');
                    fwrite($peer, "unexpected reservation\n");
                }
            } catch (AiFailure $failure) {
                fwrite($peer, $failure->reason."\n");
            }
            fclose($peer);
            exit(0);
        }
        self::assertGreaterThan(0, $pid);
        fclose($peer);
        stream_set_timeout($main, 10);
        try {
            $other = (int) fgets($main);
            self::assertGreaterThan(0, $other);
            DB::transaction(function () use ($ledger, $main, $other): void {
                $ledger->reserve('assistant', str_repeat('a', 64), 'tool', 'gpt-6-luna');
                fwrite($main, "start\n");
                $until = microtime(true) + 5;
                while (! DB::scalar('SELECT pg_backend_pid() = any(pg_blocking_pids(?))', [$other])) {
                    if (microtime(true) >= $until) {
                        self::fail('The job must wait for the outstanding reservation.');
                    }
                    usleep(10000);
                }
            });
            self::assertSame("limit\n", fgets($main));
            $this->assertDatabaseCount('ai_usage', 4);
            self::assertSame(9400, (int) DB::table('ai_usage')->sum('cost_micros'));
            Http::assertNothingSent();
        } finally {
            fclose($main);
            pcntl_waitpid($pid, $status);
        }
    }
}
