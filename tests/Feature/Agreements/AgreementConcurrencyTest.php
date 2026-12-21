<?php

declare(strict_types=1);

namespace Tests\Feature\Agreements;

use App\Actions\Agreements\RespondToAgreement;
use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Groups\ChangeGroupMembership;
use App\Actions\Groups\CreateStudyGroup;
use App\Actions\Groups\DecideGroupInvitation;
use App\Actions\Groups\InviteGroupMember;
use App\Jobs\DeliverNotification;
use App\Models\ProfileSubmission;
use App\Models\TutoringRequest;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Access\SerializesOperations;
use Tests\Feature\Participation\StudyGroupTest;
use Tests\TestCase;

final class AgreementConcurrencyTest extends TestCase
{
    use Agreements, RefreshDatabase, SerializesOperations;

    /** @var list<string> */
    protected array $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();
        RefreshDatabaseState::$migrated = false;
        $this->parties();
    }

    public function test_duplicate_preparation_and_each_order_of_matching_acceptance(): void
    {
        $r = $this->hired();
        $submit = fn () => $this->submit($r);
        $this->race($submit, $submit, '409');
        $this->assertDatabaseCount('agreement_revisions', 1);
        $this->assertDatabaseCount('agreement_acceptances', 0);
        $this->assertDatabaseCount('agreement_finalizations', 0);
        foreach ([$this->customer, $this->tutor] as $actor) {
            $sign = fn () => $this->sign($actor, $r);
            $this->race($sign, $sign);
        }
        $this->assertDatabaseCount('agreement_acceptances', 2);
        $this->assertDatabaseCount('agreement_finalizations', 1);
        foreach ([true, false] as $customerFirst) {
            $r = $this->hired();
            $this->submit($r);
            $this->race(fn () => $this->sign($customerFirst ? $this->customer : $this->tutor, $r),
                fn () => $this->sign($customerFirst ? $this->tutor : $this->customer, $r));
        }
        $this->assertDatabaseCount('agreement_acceptances', 6);
        $this->assertDatabaseCount('agreement_finalizations', 3);
        foreach (['submitted', 'accepted', 'finalized'] as $operation) {
            self::assertSame(3, DB::table('access_events')->where('action', 'agreement.'.$operation)->count());
        }
    }

    public function test_two_workers_can_commit_unrelated_revisions_before_the_same_one_unlocks(): void
    {
        $first = $this->hired();
        $other = $this->hired();
        foreach ([$first, $other] as $r) {
            $this->submit($r);
            $this->sign($this->customer, $r);
        }
        $this->race(fn () => $this->sign($this->tutor, $first), function () use ($first, $other) {
            $this->sign($this->tutor, $other);
            $this->sign($this->tutor, $first);
        }, 'ok', function () use ($other) {
            // Session two committed its own hire and is now waiting to replay session one's.
            $this->assertDatabaseHas('agreement_finalizations', ['request_id' => $other->id]);
        });
        $this->assertDatabaseCount('agreement_finalizations', 2);
    }

    public function test_a_worker_replaying_the_same_delivery_only_records_one_notice(): void
    {
        $r = $this->hired();
        $this->submit($r);
        Queue::fake([DeliverNotification::class]);
        $this->sign($this->customer, $r);
        $job = Queue::pushed(DeliverNotification::class)->sole();
        $this->race(fn () => $job->handle(), fn () => $job->handle());
        self::assertSame(1, DB::table('notifications')->where('type', 'agreement.accepted')->count());
        $this->assertDatabaseCount('agreement_acceptances', 1);
        $this->assertDatabaseCount('agreement_finalizations', 0);
    }

    /** @return array<string,array{bool}> */
    public static function orders(): array
    {
        return ['change first' => [true], 'acceptance first' => [false]];
    }

    #[DataProvider('orders')]
    public function test_counteroffers_and_withdrawn_consent_cannot_finalize_changed_terms(bool $changeFirst): void
    {
        $r = $this->hired();
        $this->submit($r);
        $this->sign($this->customer, $r);
        $change = fn () => $this->submit($r, ['revision' => 1, 'grouping' => 'separate'], $this->tutor);
        $sign = fn () => $this->sign($this->tutor, $r);
        $this->race($changeFirst ? $change : $sign, $changeFirst ? $sign : $change, '409');
        self::assertSame($changeFirst ? 2 : 1, $this->desk($r)['revision']);
        self::assertSame($changeFirst ? 0 : 1, $this->desk($r)['active']);

        $r = $this->hired();
        $response = app(RespondToAgreement::class);
        $response->execute($this->customer, $r, ['operation' => 'share', 'confirmed' => true, 'consent' => 0, 'revision' => 0, 'arrangements' => ['reading']]);
        $id = DB::table('agreement_consents')->sole()->id;
        $this->submit($r, ['consent' => $id]);
        $this->contest($r, fn () => $response->execute($this->customer, $r, ['operation' => 'revoke', 'consent' => $id, 'revision' => 1]), $changeFirst);
        self::assertTrue($this->desk($r)['history'][0]['review']);
    }

    #[DataProvider('orders')]
    public function test_owner_publication_destination_change_and_tutor_revocation(bool $changeFirst): void
    {
        $r = $this->hired();
        $this->submit($r);
        $this->contest($r, fn () => $this->commission(1), $changeFirst);
        self::assertSame(4000, $this->desk($r)['history'][0]['quote']['commission']);
        $r = $this->hired();
        $this->submit($r, ['policy' => 2]);
        $this->contest($r, fn () => $this->destination(1, '0700000022'), $changeFirst);
        self::assertSame(1, $this->desk($r)['history'][0]['quote']['destination']['version']);
        $r = $this->hired();
        $this->submit($r, ['policy' => 2, 'destination' => 2]);
        $reviewer = $this->staffReviewer('tutor');
        $submission = ProfileSubmission::where('kind', 'tutor')->sole()->id;
        $this->contest($r, fn () => $this->decideProfile($reviewer, $submission, 'revoked'), $changeFirst);
        $this->assertDatabaseHas('profile_submissions', ['id' => $submission, 'status' => 'revoked']);
    }

    #[DataProvider('orders')]
    public function test_guardian_revocation_and_group_departure(bool $changeFirst): void
    {
        $guardian = $this->participant('Almaz');
        $link = $this->link($guardian, $this->customer);
        $r = $this->hired($this->opportunity($guardian, ['kind' => 'linked', 'source' => $link]));
        $this->submit($r);
        $this->contest($r, fn () => app(ChangeGuardianLink::class)->execute($guardian, $link, 'revoke'), $changeFirst);
        $this->customer = $this->participant('Sami', 'basic');
        $learner = $this->participant('Member', 'basic');
        $group = app(CreateStudyGroup::class)->execute($this->customer, StudyGroupTest::DRAFT);
        $invite = app(InviteGroupMember::class)->execute($this->customer, $group->id, $learner->mobile);
        app(DecideGroupInvitation::class)->execute($learner, $invite->id, 'accept');
        $version = $group->refresh()->version;
        $r = $this->hired($this->opportunity($this->customer, ['kind' => 'group', 'source' => $group->id, 'source_version' => $version, 'subject' => null, 'grade' => null]));
        $this->submit($r);
        $this->contest($r, fn () => app(ChangeGroupMembership::class)->execute($learner, $group->id, 'leave', $version), $changeFirst);
    }

    private function contest(TutoringRequest $r, Closure $change, bool $changeFirst): void
    {
        $this->sign($this->customer, $r);
        $sign = fn () => $this->sign($this->tutor, $r);
        $this->race($changeFirst ? $change : $sign, $changeFirst ? $sign : $change, $changeFirst ? '409' : 'ok');
        self::assertSame($changeFirst ? 1 : 2, DB::table('agreement_acceptances')->where('request_id', $r->id)->count());
        self::assertSame($changeFirst ? 0 : 1, DB::table('agreement_finalizations')->where('request_id', $r->id)->count());
    }

    private function race(Closure $first, Closure $second, string $expected = 'ok', ?Closure $whileBlocked = null): void
    {
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
        $this->assertConcurrentOutcome($first, static function () use ($second) {
            try {
                $second();

                return 'ok';
            } catch (HttpException $failure) {
                return (string) $failure->getStatusCode();
            }
        }, $expected, $whileBlocked);
    }
}
