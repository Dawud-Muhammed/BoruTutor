<?php

declare(strict_types=1);

namespace Tests\Feature\Profiles;

use App\Actions\Access\ManageGrants;
use App\Actions\Verification\ReviewSubmission;
use App\Enums\AccountCategory;
use App\Models\Media;
use App\Models\ProfileSubmission;
use App\Models\User;
use App\Queries\TutorEligibility;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Access\SerializesOperations;
use Tests\Support\ProfileFixtures;
use Tests\TestCase;

final class ConcurrentReviewTest extends TestCase
{
    use ProfileFixtures, RefreshDatabase, SerializesOperations;

    protected array $connectionsToTransact = [];

    private User $member;

    private User $reader;

    private ProfileSubmission $submission;

    protected function setUp(): void
    {
        parent::setUp();
        RefreshDatabaseState::$migrated = false;
        $disk = Storage::fake('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('evidence'));
        $this->seed(ReferenceSeeder::class);
        $this->member = User::factory()->create();
        $this->tutor($this->member);
        $this->attachEvidence($this->member);
        $this->submission = ProfileSubmission::findOrFail($this->submitProfile($this->member, 'tutor'));
        $this->reader = $this->staffReviewer('tutor');
        $this->inspectEvidence($this->reader, $this->submission->id);
        // The race harness reconnects after fork. Rebind the queue to those new sessions too.
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
    }

    private function decide(User $reviewer, string $decision = 'approved'): string
    {
        return app(ReviewSubmission::class)->execute(
            $reviewer, $this->submission->id, $this->submission->revision, $decision, 'Checked the submitted record.',
        )->status;
    }

    public static function competingDecisions(): array
    {
        return [['approved'], ['rejected']];
    }

    #[DataProvider('competingDecisions')]
    public function test_two_reviewers_cannot_issue_duplicate_or_conflicting_decisions(string $second): void
    {
        $peer = $this->staffReviewer('tutor');
        $this->inspectEvidence($peer, $this->submission->id);

        $this->assertConcurrentOutcome(
            fn () => $this->decide($this->reader),
            fn () => $this->decide($peer, $second),
            ValidationException::class,
        );
        $this->assertDatabaseHas('profile_decisions', [
            'submission_id' => $this->submission->id, 'actor_id' => $this->reader->id, 'decision' => 'approved',
        ]);
        $this->assertDatabaseCount('profile_decisions', 1);
        $this->assertDatabaseHas('access_events', ['actor_id' => $peer->id, 'action' => 'verification.denied']);
        $this->assertTrue(app(TutorEligibility::class)->professional($this->member));
        $this->assertSingleCurrentNotification('approved');
    }

    public function test_evidence_replacement_invalidates_an_approval_waiting_for_the_member_lock(): void
    {
        $old = Media::where('purpose', 'tutor_evidence')->sole();
        $this->assertConcurrentOutcome(
            fn () => $this->attachEvidence($this->member),
            fn () => $this->decide($this->reader),
            ValidationException::class,
        );
        $this->assertSame('retired', $old->refresh()->status);
        $this->assertSame('invalidated', $this->submission->refresh()->status);
        $this->assertDatabaseMissing('profile_decisions', ['decision' => 'approved']);
        $this->assertFalse(app(TutorEligibility::class)->professional($this->member));
        $this->assertSingleCurrentNotification('invalidated');
    }

    public function test_permission_revocation_commits_before_a_waiting_review_and_denies_it(): void
    {
        $owner = User::where('category', 'owner')->first() ?? User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $grant = DB::table('staff_grants')->where('staff_id', $this->reader->id)->whereNull('revoked_at')->sole();
        $this->assertConcurrentOutcome(
            fn () => app(ManageGrants::class)->revoke($owner, $this->reader->id, $this->reader->refresh()->access_version, $grant->id, 'security'),
            fn () => $this->decide($this->reader),
            AuthorizationException::class,
        );
        $this->assertSame('pending', $this->submission->refresh()->status);
        $this->assertDatabaseCount('profile_decisions', 0);
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_suspended_member_cannot_gain_eligibility_from_a_waiting_review(): void
    {
        $this->assertConcurrentOutcome(
            fn () => User::whereKey($this->member->id)->update(['suspended_at' => now()]),
            fn () => $this->decide($this->reader),
            AuthorizationException::class,
        );
        $this->assertDatabaseCount('profile_decisions', 0);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertFalse(app(TutorEligibility::class)->professional($this->member));
    }

    public function test_rolled_back_approval_preserves_the_submission_without_an_inbox_job(): void
    {
        DB::beginTransaction();
        $this->assertSame('approved', $this->decide($this->reader));
        $this->assertDatabaseCount('jobs', 2);
        DB::rollBack();
        $this->assertSame('pending', $this->submission->refresh()->status);
        $this->assertDatabaseCount('profile_decisions', 0);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseMissing('access_events', ['action' => 'verification.approved']);
    }

    public function test_interrupted_worker_can_retry_and_replay_the_exact_approval_job_without_a_duplicate(): void
    {
        $this->assertSame('approved', $this->decide($this->reader));
        $queue = Queue::connection('database');
        $queue->pop()->fire();
        $this->assertDatabaseCount('notifications', 0);
        $approval = $queue->pop();
        $fail = true;
        Event::listen(NotificationSent::class, static function () use (&$fail): void {
            if ($fail) {
                throw new RuntimeException('Interrupted delivery');
            }
        });
        try {
            $approval->fire();
            $this->fail('Expected worker interruption.');
        } catch (RuntimeException $error) {
            $this->assertSame('Interrupted delivery', $error->getMessage());
            $approval->release();
        }
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame('approved', $this->submission->refresh()->status);

        $fail = false;
        $retry = $queue->pop();
        $this->assertSame(2, $retry->attempts());
        $retry->fire();
        $queue->pushRaw($approval->getRawBody());
        $queue->pop()->fire();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', ['type' => 'tutor.approved', 'notifiable_id' => $this->member->id]);
        $this->assertDatabaseCount('profile_decisions', 1);
    }

    private function assertSingleCurrentNotification(string $event): void
    {
        // Deliver the queued submission after the verdict. Only the current event may survive.
        $this->assertDatabaseCount('jobs', 2);
        $queue = Queue::connection('database');
        $queue->pop()->fire();
        $queue->pop()->fire();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', ['type' => 'tutor.'.$event, 'notifiable_id' => $this->member->id]);
    }
}
