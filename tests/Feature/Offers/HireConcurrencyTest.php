<?php

declare(strict_types=1);

namespace Tests\Feature\Offers;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Groups\ChangeGroupMembership;
use App\Actions\Groups\CreateStudyGroup;
use App\Actions\Groups\DecideGroupInvitation;
use App\Actions\Groups\InviteGroupMember;
use App\Actions\Offers\AcceptProposal;
use App\Actions\Offers\ManageProposal;
use App\Actions\Offers\SubmitOffer;
use App\Actions\Profiles\PublishProfile;
use App\Actions\Requests\CloseTutoringRequest;
use App\Actions\Requests\SaveTutoringRequest;
use App\Models\MemberProfile;
use App\Models\ProfileSubmission;
use App\Models\TutoringRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Access\SerializesOperations;
use Tests\Feature\Participation\StudyGroupTest;
use Tests\Support\OfferFixtures;
use Tests\TestCase;

final class HireConcurrencyTest extends TestCase
{
    use OfferFixtures,RefreshDatabase,SerializesOperations;

    /** @var list<string> */
    protected array $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();
        RefreshDatabaseState::$migrated = false;
    }

    public function test_two_sessions_select_different_tutors_and_only_one_selection_and_delivery_set_commit(): void
    {
        $customer = $this->participant();
        $first = $this->participant('First', 'tutor');
        $other = $this->participant('Second', 'tutor');
        $r = $this->opportunity($customer);
        $a = $this->apply($first, $r);
        $b = $this->apply($other, $r);
        $jobs = DB::table('jobs')->count();
        $this->race(fn () => $this->hire($customer, $r, $a), fn () => $this->hire($customer, $r, $b));
        $this->hire($customer, $r, $a);
        $this->assertDatabaseCount('tutor_hires', 1);
        $this->assertDatabaseHas('tutor_hires', ['request_id' => $r->id, 'proposal_id' => $a, 'tutor_id' => $first->id]);
        $this->assertDatabaseHas('tutor_proposals', ['id' => $a, 'status' => 'selected']);
        $this->assertDatabaseHas('tutor_proposals', ['id' => $b, 'status' => 'closed']);
        $this->assertDatabaseCount('jobs', $jobs + 3);
        self::assertSame(1, DB::table('access_events')->where('action', 'request.hired')->count());
        self::assertSame('hired', $r->refresh()->status);
        try {
            DB::table('tutor_hires')->insert(['request_id' => $r->id, 'request_version' => 1, 'proposal_id' => $b,
                'offer_id' => DB::table('proposal_offers')->where('proposal_id', $b)->value('id'),
                'customer_id' => $customer->id, 'tutor_id' => $other->id]);
            self::fail('The request must be unique in PostgreSQL.');
        } catch (QueryException $e) {
            self::assertSame('23505', $e->getCode());
        }
    }

    public function test_simultaneous_submissions_and_same_selection_are_safe_under_retries(): void
    {
        $customer = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $r = $this->opportunity($customer);
        $apply = fn () => (string) $this->apply($tutor, $r);
        $this->race($apply, $apply, HttpException::class);
        $id = DB::table('tutor_proposals')->sole()->id;
        $select = fn () => $this->hire($customer, $r, $id);
        $this->race($select, $select, 'selected');
        $this->assertDatabaseCount('tutor_hires', 1);
        $this->assertDatabaseCount('proposal_offers', 1);
    }

    public function test_revision_withdrawal_request_edit_and_closure_win_against_an_older_selection(): void
    {
        $customer = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $r = $this->opportunity($customer);
        $id = $this->apply($tutor, $r);
        $this->race(fn () => app(SubmitOffer::class)->execute($tutor, $r, 1, $id, 1, $this->offer(['amount' => '425'])),
            fn () => $this->hire($customer, $r, $id));
        $this->race(fn () => app(ManageProposal::class)->execute($tutor, $r, 1, $id, 2, 'withdraw'),
            fn () => $this->hire($customer, $r, $id, 2));
        $r = $this->opportunity($customer);
        $id = $this->apply($tutor, $r);
        $data = $this->requestData(['grade' => 'gradeNine', 'language' => 'teachEnglish', 'amount' => '550']);
        $this->race(fn () => app(SaveTutoringRequest::class)->execute($customer, $data, $r->public_id, $r->version),
            fn () => $this->hire($customer, $r, $id));
        $r->refresh();
        $this->race(fn () => app(CloseTutoringRequest::class)->execute($customer, $r->public_id, $r->version, 'closed'),
            fn () => $this->hire($customer, $r, $id));
        $this->assertDatabaseCount('tutor_hires', 0);
    }

    public function test_professional_revocation_is_seen_after_the_identity_lock(): void
    {
        $customer = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $r = $this->opportunity($customer);
        $id = $this->apply($tutor, $r);
        $reviewer = $this->staffReviewer('tutor');
        $submission = ProfileSubmission::where('kind', 'tutor')->sole()->id;
        $this->race(fn () => $this->decideProfile($reviewer, $submission, 'revoked'), fn () => $this->hire($customer, $r, $id));
        $this->assertDatabaseCount('tutor_hires', 0);
    }

    public function test_withdrawn_public_profile_suspended_tutor_and_expired_customer_cannot_be_selected(): void
    {
        $customer = $this->participant();
        $first = $this->participant('First', 'tutor');
        $other = $this->participant('Other', 'tutor');
        $r = $this->opportunity($customer);
        $a = $this->apply($first, $r);
        $b = $this->apply($other, $r);
        $profile = MemberProfile::findOrFail($first->id);
        $this->race(fn () => app(PublishProfile::class)->execute($first, $profile->version, false), fn () => $this->hire($customer, $r, $a));
        $this->race(fn () => User::whereKey($other->id)->update(['suspended_at' => now()]), fn () => $this->hire($customer, $r, $b));
        $this->race(fn () => User::whereKey($customer->id)->increment('session_version'), fn () => $this->hire($customer, $r, $b), '403');
        $this->assertDatabaseCount('tutor_hires', 0);
    }

    public function test_guardian_revocation_and_group_membership_change_require_new_authority(): void
    {
        $guardian = $this->participant('Almaz');
        $learner = $this->participant('Hana', 'basic');
        $tutor = $this->participant('Tutor', 'tutor');
        $link = $this->link($guardian, $learner);
        $r = $this->opportunity($guardian, ['kind' => 'linked', 'source' => $link]);
        $id = $this->apply($tutor, $r);
        $this->race(fn () => app(ChangeGuardianLink::class)->execute($guardian, $link, 'revoke'), fn () => $this->hire($learner, $r, $id));
        $leader = $this->participant('Sami', 'basic');
        $group = app(CreateStudyGroup::class)->execute($leader, StudyGroupTest::DRAFT);
        $invite = app(InviteGroupMember::class)->execute($leader, $group->id, $learner->mobile);
        app(DecideGroupInvitation::class)->execute($learner, $invite->id, 'accept');
        $version = $group->refresh()->version;
        $r = $this->opportunity($leader, ['kind' => 'group', 'source' => $group->id, 'source_version' => $version, 'subject' => null, 'grade' => null]);
        $id = $this->apply($tutor, $r);
        $this->race(fn () => app(ChangeGroupMembership::class)->execute($learner, $group->id, 'leave', $version), fn () => $this->hire($leader, $r, $id));
        $this->assertDatabaseCount('tutor_hires', 0);
    }

    public function test_a_second_request_can_finish_while_another_hire_is_uncommitted(): void
    {
        $owner = $this->participant('Owner');
        $other = $this->participant('Other');
        $r = $this->opportunity($owner);
        $s = $this->opportunity($other);
        $first = $this->apply($this->participant('First', 'tutor'), $r);
        $second = $this->apply($this->participant('Second', 'tutor'), $s);
        // Fork before opening either PostgreSQL connection. Both workers use
        // the normal connection for model writes and their database queue.
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
        DB::purge();
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        self::assertIsArray($pair);
        [$main, $peer] = $pair;
        $pid = pcntl_fork();
        if ($pid === 0) {
            fclose($main);
            stream_set_timeout($peer, 10);
            try {
                if (fgets($peer) === "start\n") {
                    DB::statement("SET statement_timeout='3s'");
                    fwrite($peer, $this->hire($other, $s, $second)."\n");
                }
            } catch (\Throwable $error) {
                fwrite($peer, $error::class."\n");
            }
            fclose($peer);
            exit(0);
        }
        self::assertGreaterThan(0, $pid);
        fclose($peer);
        stream_set_timeout($main, 10);
        try {
            DB::transaction(function () use ($owner, $r, $first, $main): void {
                DB::statement("SET LOCAL statement_timeout='3s'");
                self::assertSame('selected', $this->hire($owner, $r, $first));
                fwrite($main, "start\n");
                self::assertSame("selected\n", fgets($main));
                // Other worker's commit is visible before the first commit.
                $this->assertDatabaseCount('tutor_hires', 2);
            });
        } finally {
            fclose($main);
            pcntl_waitpid($pid, $status);
        }
        $this->assertDatabaseCount('tutor_hires', 2);
    }

    private function hire(User $actor, TutoringRequest $r, int $id, int $version = 1): string
    {
        try {
            app(AcceptProposal::class)->execute($actor, $r, $r->revision, $id, $version);

            return 'selected';
        } catch (HttpException $e) {
            return (string) $e->getStatusCode();
        }
    }

    /** @param \Closure():mixed $first
     * @param \Closure():string $second */
    private function race(\Closure $first, \Closure $second, string $expected = '409'): void
    {
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
        $this->assertConcurrentOutcome($first, $second, $expected);
    }
}
