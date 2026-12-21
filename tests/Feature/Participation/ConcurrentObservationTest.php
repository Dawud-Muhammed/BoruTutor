<?php

declare(strict_types=1);

namespace Tests\Feature\Participation;

use App\Actions\Observation\WithdrawObserverConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Access\SerializesOperations;
use Tests\TestCase;

final class ConcurrentObservationTest extends TestCase
{
    use ObservationFixtures, RefreshDatabase, SerializesOperations;

    protected array $connectionsToTransact = [];

    public function test_observation_access_waits_for_pending_withdrawal_and_rechecks_committed_decisions(): void
    {
        RefreshDatabaseState::$migrated = false;
        $guardian = $this->participant();
        $learner = $this->participant();
        $host = $this->participant('Tutor', 'tutor');
        $roster = $this->roster($guardian, [$this->link($guardian, $learner)]);
        $revision = $this->arrange($guardian, $roster, $host);
        $request = $this->observe($guardian, $revision);
        $this->accept($request, $learner, $host);
        self::assertTrue($this->allowed($guardian, $revision));

        // Rebind notification storage to the connections opened by the forked race harness.
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
        $this->assertConcurrentOutcome(
            static fn () => app(WithdrawObserverConsent::class)->execute($learner, $request->id),
            fn (): string => $this->allowed($guardian, $revision) ? 'allowed' : 'blocked',
            'blocked'
        );
        self::assertFalse($this->allowed($guardian, $revision));
        self::assertSame('withdrawn', $request->refresh()->outcome());
        $this->assertDatabaseCount('observation_decisions', 3);
    }
}
