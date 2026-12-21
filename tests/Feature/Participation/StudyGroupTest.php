<?php

declare(strict_types=1);

namespace Tests\Feature\Participation;

use App\Actions\Auth\DeleteMemberAccount;
use App\Actions\Groups\ChangeGroupMembership;
use App\Actions\Groups\CreateStudyGroup;
use App\Actions\Groups\DecideGroupInvitation;
use App\Actions\Groups\InviteGroupMember;
use App\Actions\Participation\FreezeRoster;
use App\Actions\Profiles\UpdateMemberProfile;
use App\Models\GroupInvitation;
use App\Models\GroupMembership;
use App\Models\MemberProfile;
use App\Models\ProfileSubmission;
use App\Models\StudyGroup;
use App\Models\User;
use App\Queries\ParticipantAuthority;
use App\Queries\StudyGroupWorkspace;
use App\Queries\TutorEligibility;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StudyGroupTest extends TestCase
{
    use Participants, RefreshDatabase;

    public const DRAFT = [
        'name' => 'Algebra study circle', 'objective' => 'Practice equations in pairs.',
        'subject' => 'subjectMath', 'grade' => 'gradeNine', 'language' => 'teachEnglish', 'format' => 'formatOnline',
        'area' => null, 'accommodation' => 'supportCaptions', 'confirmed' => true,
    ];

    private User $leader;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->leader = $this->participant('Sami', 'basic');
        $this->member = $this->participant('Hana', 'basic');
    }

    private function createGroup(): StudyGroup
    {
        return app(CreateStudyGroup::class)->execute($this->leader, self::DRAFT);
    }

    private function invitation(StudyGroup $group, ?User $target = null): GroupInvitation
    {
        return app(InviteGroupMember::class)->execute($this->leader, $group->id, ($target ?? $this->member)->mobile);
    }

    public function test_only_approved_basic_members_can_create_with_current_references_and_server_selected_leader(): void
    {
        $this->asParticipant($this->participant('Nardos', 'pending'))->postJson('/groups', self::DRAFT)->assertForbidden();
        $this->asParticipant($this->leader)->postJson('/groups', ['group_leader_id' => $this->member->id] + self::DRAFT)->assertUnprocessable();
        $this->postJson('/groups', ['name' => 'Contact 0911111111'] + self::DRAFT)->assertJsonValidationErrors('name');
        $this->postJson('/groups', ['format' => 'formatInPerson'] + self::DRAFT)->assertJsonValidationErrors('area');
        $this->postJson('/groups', ['grade' => 'subjectMath'] + self::DRAFT)->assertJsonValidationErrors('grade');
        $this->postJson('/groups', self::DRAFT)->assertRedirect();
        $this->postJson('/groups', self::DRAFT)->assertJsonValidationErrors('name');
        $group = StudyGroup::sole();
        self::assertSame($this->leader->id, $group->leader_id);
        $this->assertDatabaseHas('group_memberships', ['study_group_id' => $group->id, 'user_id' => $this->leader->id, 'group_invitation_id' => null]);
        self::assertFalse(app(TutorEligibility::class)->professional($this->leader));
        $this->get('/groups')->assertOk()->assertInertia(fn (Assert $page) => $page->where('groups.data.0.count', 1)->where('groups.data.0.leader', true));
    }

    public function test_invitation_scope_replay_decline_expiry_cancellation_and_reinvitation(): void
    {
        $group = $this->createGroup();
        $invite = $this->invitation($group);
        $decision = '/groups/invitations/'.$invite->id;
        $accept = ['operation' => 'accept', 'confirmed' => true];
        $this->asParticipant($this->leader)->postJson($decision, $accept)->assertForbidden();
        $this->asParticipant($this->participant('Abel', 'basic'))->postJson($decision, $accept)->assertForbidden();
        $this->asParticipant($this->member)->get('/groups/'.$group->id)->assertForbidden();
        $this->get('/groups')->assertOk()->assertInertia(fn (Assert $page) => $page->where('incoming.data.0.details.name', $group->name)
            ->where('incoming.data.0.leaderName', 'Sami')->missing('incoming.data.0.user_id'));
        $this->postJson($decision, ['operation' => 'cancel', 'confirmed' => true])->assertForbidden();
        $this->postJson($decision, ['operation' => 'decline', 'confirmed' => true])->assertRedirect();
        $this->postJson($decision, $accept)->assertUnprocessable();

        $expired = $this->invitation($group);
        $this->travel(8)->days();
        $this->postJson('/groups/invitations/'.$expired->id, $accept)->assertUnprocessable();
        self::assertSame('expired', $expired->refresh()->status);
        $cancelled = $this->invitation($group);
        app(DecideGroupInvitation::class)->execute($this->leader, $cancelled->id, 'cancel');
        $this->postJson('/groups/invitations/'.$cancelled->id, $accept)->assertUnprocessable();
        $this->assertDatabaseCount('group_memberships', 1);

        $last = $this->invitation($group);
        $this->postJson('/groups/invitations/'.$last->id, $accept)->assertRedirect();
        $this->postJson('/groups/invitations/'.$last->id, $accept)->assertUnprocessable();
        self::assertFalse(app(TutorEligibility::class)->professional($this->member));
        self::assertSame(2, $group->refresh()->version);
        $this->assertDatabaseCount('group_memberships', 2);
        $this->assertDatabaseHas('group_memberships', ['user_id' => $this->member->id, 'group_invitation_id' => $last->id, 'status' => 'active']);
    }

    public function test_private_receipts_do_not_disclose_account_availability_and_approval_is_rechecked(): void
    {
        $group = $this->createGroup();
        $pending = $this->participant('Sara', 'pending');
        $this->asParticipant($this->leader)->postJson('/groups/'.$group->id.'/invite', ['mobile' => $this->leader->mobile])->assertJsonValidationErrors('mobile');
        $this->postJson('/groups/'.$group->id.'/invite', ['mobile' => $pending->mobile])->assertRedirect();
        $this->postJson('/groups/'.$group->id.'/invite', ['mobile' => '+251912345678'])->assertRedirect();
        $this->assertDatabaseMissing('group_invitations', ['user_id' => $pending->id]);
        $invite = $this->invitation($group);
        $this->get('/groups/'.$group->id)->assertOk()->assertInertia(fn (Assert $page) => $page->has('outgoing.data', 3)
            ->missing('outgoing.data.0.user_id')->missing('outgoing.data.1.user_id')->where('outgoing.data.1.pending', true)
            ->where('outgoing.data.2.pending', true)->has('roster.data', 1))->assertDontSee('Sara')->assertDontSee('Hana');
        $submission = ProfileSubmission::whereHas('record', fn ($q) => $q->where('subject_id', $this->member->id))->sole();
        $this->decideProfile($this->staffReviewer('basic'), $submission->id, 'revoked');
        $this->asParticipant($this->member)->postJson('/groups/invitations/'.$invite->id, ['operation' => 'accept', 'confirmed' => true])->assertForbidden();
        $this->assertDatabaseCount('group_memberships', 1);
    }

    public function test_changed_mobile_and_suspended_leader_cannot_complete_an_invitation(): void
    {
        $group = $this->createGroup();
        $invite = $this->invitation($group);
        $path = '/groups/invitations/'.$invite->id;
        $accept = ['operation' => 'accept', 'confirmed' => true];
        $mobile = $this->member->mobile;
        $this->member->forceFill(['mobile' => '+251799999998'])->save();
        $this->asParticipant($this->member)->get('/groups')->assertInertia(fn (Assert $page) => $page
            ->where('incoming.data.0.details', null)->missing('incoming.data.0.recipient_digest'));
        $this->postJson($path, $accept)->assertForbidden();
        $this->member->forceFill(['mobile' => $mobile])->save();
        $this->leader->forceFill(['suspended_at' => now()])->save();
        $this->postJson($path, $accept)->assertForbidden();
        $this->assertDatabaseCount('group_memberships', 1);
        $this->assertDatabaseMissing('access_events', ['action' => 'group.accepted']);
    }

    public function test_an_invitation_after_a_verified_number_change_replaces_the_unusable_request(): void
    {
        $group = $this->createGroup();
        $old = $this->invitation($group);
        $this->member->forceFill(['mobile' => '+251799999998', 'mobile_verified_at' => now()])->save();
        $new = $this->invitation($group);
        self::assertNotSame($old->id, $new->id);
        self::assertSame('cancelled', $old->refresh()->status);
        self::assertSame($new->id, $this->invitation($group)->id);
        self::assertSame(1, GroupInvitation::where('status', 'pending')->count());
        $this->assertDatabaseHas('access_events', ['action' => 'group.cancelled', 'reference' => (string) $old->id]);
        $accept = ['operation' => 'accept', 'confirmed' => true];
        $this->asParticipant($this->member)->postJson('/groups/invitations/'.$old->id, $accept)->assertUnprocessable();
        $this->postJson('/groups/invitations/'.$new->id, $accept)->assertRedirect();
        $this->assertDatabaseHas('group_memberships', ['user_id' => $this->member->id, 'group_invitation_id' => $new->id]);
    }

    public function test_daily_recipient_limit_applies_after_cancellation_without_disclosing_availability(): void
    {
        $group = $this->createGroup();
        foreach (range(1, 3) as $_) {
            app(DecideGroupInvitation::class)->execute($this->leader, $this->invitation($group)->id, 'cancel');
        }
        $this->asParticipant($this->leader)->postJson('/groups/'.$group->id.'/invite', ['mobile' => $this->member->mobile])
            ->assertJsonValidationErrors('mobile');
        $this->assertDatabaseCount('group_invitations', 3);
        $this->travel(25)->hours();
        self::assertSame('pending', $this->invitation($group)->status);
    }

    public function test_postgres_blocks_membership_via_a_pending_invitation(): void
    {
        $group = $this->createGroup();
        $invite = $this->invitation($group);
        try {
            DB::transaction(fn () => GroupMembership::join($group, $this->member, $invite));
            self::fail('Expected a membership foreign key violation.');
        } catch (QueryException $exception) {
            self::assertSame('23503', $exception->getCode());
        }
        $this->assertDatabaseCount('group_memberships', 1);
    }

    public function test_unsolicited_invitation_does_not_prevent_account_deletion_or_transfer_to_the_next_mobile_owner(): void
    {
        $group = $this->createGroup();
        $decision = $this->invitation($group);
        app(DecideGroupInvitation::class)->execute($this->member, $decision->id, 'decline');
        $pending = $this->invitation($group);
        $mobile = $this->member->mobile;
        app(DeleteMemberAccount::class)->execute($this->member);
        $this->assertDatabaseMissing('users', ['id' => $this->member->id]);
        self::assertNull($pending->refresh()->user_id);
        self::assertNull($decision->refresh()->user_id);
        self::assertSame('declined', $decision->status);
        $other = $this->participant('Ruth', 'basic');
        $other->forceFill(['mobile' => $mobile])->save();
        $this->asParticipant($other)->postJson('/groups/invitations/'.$pending->id, ['operation' => 'accept', 'confirmed' => true])->assertForbidden();
        $this->assertDatabaseCount('group_memberships', 1);
    }

    public function test_private_concern_is_acknowledged_once_and_confers_no_other_authority(): void
    {
        $group = $this->createGroup();
        app(DecideGroupInvitation::class)->execute($this->member, $this->invitation($group)->id, 'accept');
        $base = '/groups/'.$group->id;
        $membership = GroupMembership::where('user_id', $this->member->id)->sole();
        $payload = ['membership_id' => $membership->id, 'issue' => 'privacy', 'description' => 'A private concern about the room.', 'submission' => (string) Str::uuid(), 'confirmed' => true];
        $this->asParticipant($this->member)->postJson($base.'/invite', ['mobile' => $this->leader->mobile])->assertForbidden();
        $this->postJson($base.'/members', ['operation' => 'archive', 'confirmed' => true, 'version' => 2])->assertForbidden();
        $this->postJson($base.'/concerns', ['confirmed' => false] + $payload)->assertUnprocessable();
        $this->postJson($base.'/concerns', $payload)->assertRedirect();
        $this->postJson($base.'/concerns', $payload)->assertRedirect();
        $this->postJson($base.'/concerns', ['description' => 'This is a changed description.'] + $payload)->assertUnprocessable();
        $row = DB::table('participant_concerns')->sole();
        self::assertSame($payload['description'], Crypt::decryptString($row->description));
        self::assertSame(1, DB::table('access_events')->where('action', 'concern.reported')->count());
        $this->get($base)->assertOk()->assertInertia(fn (Assert $page) => $page->where('outgoing', null)->where('reportedAt', fn ($time) => is_string($time)))
            ->assertDontSee($this->leader->mobile)->assertDontSee($payload['description']);
        $this->asParticipant($this->leader)->get($base)->assertOk()->assertInertia(fn (Assert $page) => $page->where('reportedAt', null))
            ->assertDontSee($payload['description'])->assertDontSee($this->member->mobile);
        $this->asParticipant($this->staffReviewer('basic'))->get($base)->assertForbidden();
        $this->asParticipant($this->participant('Abel', 'basic'))->postJson($base.'/concerns', $payload)->assertForbidden();
        $revision = app(FreezeRoster::class)->execute($this->leader, 'group', $group->id, 2, $this->participant('Rahel', 'tutor'));
        foreach (['request', 'invite_tutor', 'negotiate', 'accept', 'pay', 'approve', 'dispute'] as $operation) {
            self::assertFalse(app(ParticipantAuthority::class)->permits($this->member, $revision, $operation));
        }
    }

    public function test_rejoining_does_not_rebind_private_concerns_or_stale_forms(): void
    {
        $group = $this->createGroup();
        $decide = app(DecideGroupInvitation::class);
        $decide->execute($this->member, $this->invitation($group)->id, 'accept');
        $workspace = app(StudyGroupWorkspace::class);
        $initial = $workspace->show($this->member, $group->id);
        $report = ['membership_id' => $initial['membership'], 'submission' => $initial['submission'],
            'issue' => 'privacy', 'description' => 'A confidential request to review.', 'confirmed' => true];
        $path = '/groups/'.$group->id.'/concerns';
        $this->asParticipant($this->member)->postJson($path, $report)->assertRedirect();
        app(ChangeGroupMembership::class)->execute($this->member, $group->id, 'leave', 2);
        $decide->execute($this->member, $this->invitation($group)->id, 'accept');
        $current = $workspace->show($this->member, $group->id);
        self::assertNotSame($initial['membership'], $current['membership']);
        self::assertNull($current['reportedAt']);
        $this->postJson($path, $report)->assertUnprocessable();
        $this->postJson($path, ['membership_id' => $current['membership']] + $report)->assertUnprocessable();
        $this->assertDatabaseCount('participant_concerns', 1);
        $this->postJson($path, ['membership_id' => $current['membership'], 'submission' => $current['submission']] + $report)->assertRedirect();
        $this->assertDatabaseCount('participant_concerns', 2);
    }

    public function test_only_the_leader_can_resolve_an_unavailable_membership_without_exposing_a_personal_profile(): void
    {
        $group = $this->createGroup();
        $other = $this->participant('Other learner', 'basic');
        foreach ([$this->member, $other] as $learner) {
            app(DecideGroupInvitation::class)->execute($learner, $this->invitation($group, $learner)->id, 'accept');
        }
        $blocked = GroupMembership::where('user_id', $this->member->id)->sole();
        $this->member->forceFill(['suspended_at' => now()])->save();
        $path = '/groups/'.$group->id;
        $remove = ['operation' => 'remove', 'membership_id' => $blocked->id, 'confirmed' => true, 'version' => 3];
        $this->asParticipant($other)->get($path)->assertInertia(fn (Assert $page) => $page
            ->where('unavailable', null)->has('roster.data', 2))->assertDontSee($this->member->name);
        $this->postJson($path.'/members', $remove)->assertForbidden();
        $this->asParticipant($this->leader)->get($path)->assertInertia(fn (Assert $page) => $page
            ->has('roster.data', 2)->has('unavailable.data', 1)->where('unavailable.data.0', $blocked->id))
            ->assertDontSee($this->member->name)->assertDontSee($this->member->mobile);
        $this->postJson($path.'/members', $remove)->assertRedirect();
        self::assertSame('removed', $blocked->refresh()->status);
        $snapshot = app(FreezeRoster::class)->execute($this->leader, 'group', $group->id, 4, $this->participant('Tutor', 'tutor'));
        self::assertSame(2, $snapshot->members()->count());
    }

    public function test_membership_changes_require_confirmation_and_current_version_and_preserve_accepted_roster(): void
    {
        $group = $this->createGroup();
        app(DecideGroupInvitation::class)->execute($this->member, $this->invitation($group)->id, 'accept');
        $revision = app(FreezeRoster::class)->execute($this->leader, 'group', $group->id, 2, $this->participant('Rahel', 'tutor'));
        $change = '/groups/'.$group->id.'/members';
        $id = GroupMembership::where('user_id', $this->member->id)->sole()->id;
        $remove = ['operation' => 'remove', 'membership_id' => $id, 'confirmed' => true, 'version' => 2];
        $this->asParticipant($this->leader)->postJson($change, ['version' => 1] + $remove)->assertUnprocessable();
        $this->postJson($change, ['confirmed' => false] + $remove)->assertUnprocessable();
        $this->postJson($change, $remove)->assertRedirect();
        $this->asParticipant($this->member)->get('/groups/'.$group->id)->assertForbidden();
        self::assertSame(2, $revision->members()->count());
        self::assertFalse(app(ParticipantAuthority::class)->current($revision));
        app(DecideGroupInvitation::class)->execute($this->member, $this->invitation($group)->id, 'accept');
        $this->postJson($change, ['operation' => 'leave', 'confirmed' => true, 'version' => 4])->assertRedirect();
        $pending = $this->invitation($group);
        app(ChangeGroupMembership::class)->execute($this->leader, $group->id, 'archive', 5);
        self::assertSame('cancelled', $pending->refresh()->status);
        self::assertSame('archived', $group->refresh()->status);
        $this->asParticipant($this->leader)->postJson('/groups/'.$group->id.'/invite', ['mobile' => $this->member->mobile])->assertForbidden();
    }

    public function test_private_lists_have_flat_query_counts_and_paginate_independently(): void
    {
        $group = $this->createGroup();
        $this->invitation($group);
        $workspace = app(StudyGroupWorkspace::class);
        $measure = function (int $total) use ($group, $workspace): array {
            DB::enableQueryLog();
            try {
                $counts = [];
                DB::flushQueryLog();
                $groups = $workspace->index($this->leader)['groups'];
                $counts['groups'] = count(DB::getQueryLog());
                DB::flushQueryLog();
                $incoming = $workspace->index($this->member)['incoming'];
                $counts['incoming'] = count(DB::getQueryLog());
                DB::flushQueryLog();
                $detail = $workspace->show($this->leader, $group->id);
                $counts['detail'] = count(DB::getQueryLog());
                foreach ([$groups, $incoming, $detail['roster'], $detail['history'], $detail['outgoing']] as $page) {
                    self::assertSame($total, $page['total']);
                    self::assertCount(min(8, $total), $page['data']);
                }

                return $counts;
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        };
        $single = $measure(1);
        foreach (['Abel', 'Liya', 'Kebede', 'Ruth', 'Feven', 'Meron', 'Bethel', 'Nardos'] as $name) {
            $learner = $this->participant($name, 'basic');
            app(DecideGroupInvitation::class)->execute($learner, $this->invitation($group, $learner)->id, 'accept');
            $other = app(CreateStudyGroup::class)->execute($this->leader, ['name' => 'Practice with '.$name] + self::DRAFT);
            $this->invitation($other);
        }
        self::assertSame($single, $measure(9));
        $this->asParticipant($this->leader)->get('/groups/'.$group->id.'?rosterPage=2')->assertInertia(fn (Assert $page) => $page
            ->has('roster.data', 1)->has('outgoing.data', 8)->has('history.data', 8));
    }

    public function test_ineligible_members_disappear_and_ineligible_leadership_is_never_reassigned(): void
    {
        $group = $this->createGroup();
        app(DecideGroupInvitation::class)->execute($this->member, $this->invitation($group)->id, 'accept');
        $other = $this->participant('Abel', 'basic');
        $invite = $this->invitation($group, $other);
        $revision = app(FreezeRoster::class)->execute($this->leader, 'group', $group->id, 2, $this->participant('Rahel', 'tutor'));
        app(UpdateMemberProfile::class)->execute($this->leader, MemberProfile::findOrFail($this->leader->id)->version, 'Sami', 'My introduction has changed.');
        $this->asParticipant($this->member)->get('/groups/'.$group->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('roster.data', 1)->where('roster.data.0.name', 'Hana')->where('group.leaderName', null));
        $this->asParticipant($other)->postJson('/groups/invitations/'.$invite->id, ['operation' => 'accept', 'confirmed' => true])->assertForbidden();
        self::assertFalse(app(ParticipantAuthority::class)->permits($this->member, $revision, 'pay'));
        self::assertFalse(app(ParticipantAuthority::class)->permits($this->leader, $revision, 'pay'));
        self::assertSame($this->leader->id, $group->refresh()->leader_id);
        app(ChangeGroupMembership::class)->execute($this->leader, $group->id, 'archive', 2);
        self::assertSame('archived', $group->refresh()->status);
    }
}
