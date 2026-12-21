<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use Closure;
use Illuminate\Support\Facades\DB;

trait SerializesOperations
{
    /**
     * Run two separate PostgreSQL sessions. Commit the first change only after the second has blocked on it.
     *
     * @param  Closure():void  $first
     * @param  Closure():string  $second
     * @param  (Closure():void)|null  $whileBlocked
     */
    private function assertConcurrentOutcome(Closure $first, Closure $second, string $expected, ?Closure $whileBlocked = null): void
    {
        DB::purge();
        [$main, $peer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        $pid = pcntl_fork();
        if ($pid === 0) {
            fclose($main);
            stream_set_timeout($peer, 10);
            fwrite($peer, DB::scalar('select pg_backend_pid()')."\n");
            if (fgets($peer) === "start\n") {
                try {
                    fwrite($peer, $second()."\n");
                } catch (\Throwable $error) {
                    fwrite($peer, $error::class."\n");
                }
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
            DB::transaction(static function () use ($first, $main, $other, $whileBlocked): void {
                $first();
                fwrite($main, "start\n");
                $until = microtime(true) + 5;
                while (! DB::scalar('SELECT pg_backend_pid() = any(pg_blocking_pids(?))', [$other])) {
                    if (microtime(true) >= $until) {
                        self::fail('The second request must wait for the pending access change.');
                    }
                    usleep(10000);
                }
                if ($whileBlocked) {
                    $whileBlocked();
                }
            });
            self::assertSame($expected."\n", fgets($main));
        } finally {
            fclose($main);
            pcntl_waitpid($pid, $status);
        }
    }
}
