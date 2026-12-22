<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use Closure;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Access\SerializesOperations;

trait BookingRaces
{
    use BookingScenarios, RefreshDatabase, SerializesOperations;

    /** @var list<string> */
    protected array $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();
        RefreshDatabaseState::$migrated = false;
        $this->setupWeek();
    }

    public static function orders(): array
    {
        return ['first wins' => [true], 'other wins' => [false]];
    }

    /** The existing harness reconnects after fork and requires pg_blocking_pids evidence before committing. */
    private function race(Closure $first, Closure $second, string $expected = 'ok', ?Closure $whileBlocked = null): void
    {
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
        $this->assertConcurrentOutcome($first, static function () use ($second) {
            try {
                $second();

                return 'ok';
            } catch (DomainException $error) {
                return $error->getMessage();
            } catch (HttpException $error) {
                return (string) $error->getStatusCode();
            }
        }, $expected, $whileBlocked);
    }
}
