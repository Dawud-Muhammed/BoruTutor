<?php

declare(strict_types=1);

namespace Tests\Feature\Family;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Family\RequestGuardianLink;
use App\Actions\Family\SaveFamilyRoster;
use App\Models\GuardianLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Access\SerializesOperations;
use Tests\TestCase;

final class ConcurrentFamilyTest extends TestCase
{
    use FamilyFixtures,RefreshDatabase,SerializesOperations;

    protected array $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();
        RefreshDatabaseState::$migrated = false;
    }

    private function resetDeliveryConnection(): void
    {
        // The race harness opens a new PostgreSQL session in each process.
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
    }

    public function test_racing_duplicates_produce_one_pending_request_and_one_acceptance_notice(): void
    {
        $guardian = $this->participant();
        $learner = $this->participant();
        $request = static fn () => app(RequestGuardianLink::class)->execute($guardian, $learner->mobile);
        $this->resetDeliveryConnection();
        $this->assertConcurrentOutcome($request, static fn (): string => $request()->status, 'pending');
        $link = GuardianLink::sole();
        self::assertSame(1, DB::table('access_events')->where('action', 'guardian.requested')->count());
        $accept = static fn () => app(ChangeGuardianLink::class)->execute($learner, $link->id, 'accept');
        $this->resetDeliveryConnection();
        $this->assertConcurrentOutcome($accept, static fn (): string => $accept()->status, 'accepted');
        self::assertSame(1, DB::table('access_events')->where('action', 'guardian.accepted')->count());
        self::assertSame('accepted', $link->refresh()->status);
        $this->assertDatabaseCount('jobs', 2);
    }

    public function test_cancellation_that_commits_before_acceptance_wins(): void
    {
        $guardian = $this->participant();
        $learner = $this->participant();
        $link = app(RequestGuardianLink::class)->execute($guardian, $learner->mobile);
        $this->resetDeliveryConnection();
        $this->assertConcurrentOutcome(
            static fn () => app(ChangeGuardianLink::class)->execute($guardian, $link->id, 'cancel'),
            static fn (): string => app(ChangeGuardianLink::class)->execute($learner, $link->id, 'accept')->status,
            ValidationException::class);
        self::assertSame('cancelled', $link->refresh()->status);
        self::assertNull($link->accepted_at);
        $this->assertDatabaseMissing('access_events', ['action' => 'guardian.accepted']);
    }

    public function test_first_concurrent_edit_wins_and_a_revoked_link_cannot_be_saved(): void
    {
        $guardian = $this->participant();
        $learner = $this->participant();
        $link = $this->link($guardian, $learner);
        $first = $this->preparation($link);
        $writer = app(SaveFamilyRoster::class);
        $roster = $writer->execute($guardian, $first);
        $edit = ['roster' => $roster->id, 'version' => 1] + $first;
        $this->resetDeliveryConnection();
        $this->assertConcurrentOutcome(
            static fn () => $writer->execute($guardian, ['format' => 'formatInPerson'] + $edit),
            static fn (): string => $writer->execute($guardian, ['language' => 'teachSomali'] + $edit)->language,
            ValidationException::class);
        self::assertSame('formatInPerson', $roster->refresh()->format);
        self::assertSame('teachEnglish', $roster->language);
        $this->resetDeliveryConnection();
        $this->assertConcurrentOutcome(
            static fn () => app(ChangeGuardianLink::class)->execute($learner, $link->id, 'revoke'),
            static fn (): string => $writer->execute($guardian, ['version' => 2] + $edit)->language,
            ValidationException::class);
        self::assertSame(2, $roster->refresh()->version);
        self::assertSame('revoked', $link->refresh()->status);
        self::assertSame(1, DB::table('access_events')->where('action', 'family.updated')->count());
    }
}
