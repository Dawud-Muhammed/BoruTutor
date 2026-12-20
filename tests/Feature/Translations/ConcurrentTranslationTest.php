<?php

declare(strict_types=1);

namespace Tests\Feature\Translations;

use App\Actions\Translation\ResolveTranslation;
use App\Services\Translation\FixtureTranslations;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;
use Throwable;

final class ConcurrentTranslationTest extends TestCase
{
    use RefreshDatabase;

    protected array $connectionsToTransact = [];

    public function test_two_guest_requests_for_one_revision_enqueue_exactly_one_job_after_commit(): void
    {
        RefreshDatabaseState::$migrated = false;
        config(['ai.translation' => true, 'ai.fake' => true, 'ai.demo' => true]);
        $source = FixtureTranslations::seed()['A'];
        $resolve = app(ResolveTranslation::class);
        DB::purge();
        // RefreshDatabase treats level one as committed. Both connections here use real commits.
        $this->app->instance('db.transactions', new DatabaseTransactionsManager);
        [$main,$peer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        $pid = pcntl_fork();
        if ($pid === -1) {
            throw new RuntimeException('Unable to start second connection.');
        }
        if ($pid === 0) {
            fclose($main);
            stream_set_timeout($peer, 10);
            try {
                fwrite($peer, $this->backendId()."\n");
                if (fgets($peer) === "start\n") {
                    $result = $resolve->execute($source->id, 'am', null, str_repeat('0', 64));
                    fwrite($peer, $result['status']."\n");
                }
            } catch (Throwable $error) {
                fwrite($peer, $error::class."\n");
            }
            fclose($peer);
            exit(0);
        }
        fclose($peer);
        stream_set_timeout($main, 10);
        try {
            $other = (int) fgets($main);
            $this->assertGreaterThan(0, $other);
            $this->assertNotSame($other, $this->backendId());
            DB::transaction(function () use ($main, $source, $resolve, $other): void {
                $first = $resolve->execute($source->id, 'am', null, '0'.str_repeat('a', 63));
                $this->assertSame('pending', $first['status']);
                $this->assertDatabaseCount('jobs', 0);
                fwrite($main, "start\n");
                $until = microtime(true) + 5;
                while (! DB::scalar('SELECT pg_backend_pid() = any(pg_blocking_pids(?))', [$other])) {
                    if (microtime(true) >= $until) {
                        $this->fail('Second connection never waited for the first writer.');
                    }
                    usleep(10000);
                }
            });
            $this->assertSame("pending\n", fgets($main));
            $this->assertDatabaseCount('jobs', 1);
            $this->assertDatabaseCount('content_translations', 1);
            $this->assertDatabaseCount('ai_usage', 0);
        } finally {
            fclose($main);
            pcntl_waitpid($pid, $status);
        }
    }

    private function backendId(): int
    {
        $id = DB::scalar("SELECT pg_backend_pid() WHERE current_database() = 'borututor_test' AND current_user = 'borututor_test'");
        if (! is_int($id)) {
            throw new RuntimeException('Unsafe concurrency test database.');
        }

        return $id;
    }
}
