<?php

declare(strict_types=1);

namespace Tests\Feature\Participation;

use App\Actions\Groups\ChangeGroupMembership;
use App\Actions\Groups\CreateStudyGroup;
use App\Actions\Groups\DecideGroupInvitation;
use App\Actions\Groups\InviteGroupMember;
use App\Actions\Participation\FreezeRoster;
use App\Actions\Profiles\UpdateMemberProfile;
use App\Models\GroupMembership;
use App\Models\MemberProfile;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Access\SerializesOperations;
use Tests\TestCase;

final class ConcurrentStudyGroupTest extends TestCase
{
    use Participants, RefreshDatabase, SerializesOperations;

    protected array $connectionsToTransact = [];

    public function test_concurrent_invites_and_acceptances_commit_one_membership_and_one_notice(): void
    {
        RefreshDatabaseState::$migrated = false;
        $leader = $this->participant('Sami', 'basic');
        $member = $this->participant('Hana', 'basic');
        $group = app(CreateStudyGroup::class)->execute($leader, StudyGroupTest::DRAFT);
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
        $jobs = DB::table('jobs')->count();
        $invite = static fn () => app(InviteGroupMember::class)->execute($leader, $group->id, $member->mobile);
        $this->assertConcurrentOutcome($invite, static fn () => $invite()->status, 'pending');
        $this->assertDatabaseCount('group_invitations', 1);
        $this->assertDatabaseCount('jobs', $jobs + 1);
        $id = $invite()->id;
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
        $accept = static fn () => app(DecideGroupInvitation::class)->execute($member, $id, 'accept');
        $this->assertConcurrentOutcome($accept, static fn () => $accept()->status, ValidationException::class);
        $this->assertDatabaseCount('jobs', $jobs + 2);
        self::assertSame(1, GroupMembership::where('user_id', $member->id)->count());
        self::assertSame(1, DB::table('access_events')->where('action', 'group.accepted')->count());
    }

    public function test_cancellation_before_acceptance_and_removal_before_freeze_block_stale_operations(): void
    {
        RefreshDatabaseState::$migrated = false;
        $leader = $this->participant('Sami', 'basic');
        $member = $this->participant('Hana', 'basic');
        $tutor = $this->participant('Rahel', 'tutor');
        $group = app(CreateStudyGroup::class)->execute($leader, StudyGroupTest::DRAFT);
        $invite = app(InviteGroupMember::class)->execute($leader, $group->id, $member->mobile);
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
        $this->assertConcurrentOutcome(
            static fn () => app(DecideGroupInvitation::class)->execute($leader, $invite->id, 'cancel'),
            static fn () => app(DecideGroupInvitation::class)->execute($member, $invite->id, 'accept')->status,
            ValidationException::class,
        );
        $this->assertDatabaseCount('group_memberships', 1);
        self::assertSame('cancelled', $invite->refresh()->status);
        $new = app(InviteGroupMember::class)->execute($leader, $group->id, $member->mobile);
        app(DecideGroupInvitation::class)->execute($member, $new->id, 'accept');
        $membershipId = GroupMembership::where('user_id', $member->id)->sole()->id;
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
        $this->assertConcurrentOutcome(
            static fn () => app(ChangeGroupMembership::class)->execute($leader, $group->id, 'remove', 2, $membershipId),
            static fn () => (string) app(FreezeRoster::class)->execute($leader, 'group', $group->id, 2, $tutor)->id,
            HttpException::class,
        );
        self::assertSame(3, $group->refresh()->version);
        $this->assertDatabaseCount('participation_revisions', 0);
        $this->assertDatabaseCount('participation_members', 0);
    }

    public function test_profile_approval_lost_while_accepting_blocks_membership(): void
    {
        RefreshDatabaseState::$migrated = false;
        $leader = $this->participant('Sami', 'basic');
        $member = $this->participant('Hana', 'basic');
        $group = app(CreateStudyGroup::class)->execute($leader, StudyGroupTest::DRAFT);
        $invite = app(InviteGroupMember::class)->execute($leader, $group->id, $member->mobile);
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
        $this->assertConcurrentOutcome(
            static fn () => app(UpdateMemberProfile::class)->execute($member, MemberProfile::findOrFail($member->id)->version, 'Hana', 'Changing my introduction.'),
            static fn () => app(DecideGroupInvitation::class)->execute($member, $invite->id, 'accept')->status,
            AuthorizationException::class,
        );
        $this->assertDatabaseCount('group_memberships', 1);
        $this->assertDatabaseMissing('access_events', ['action' => 'group.accepted']);
    }
}
