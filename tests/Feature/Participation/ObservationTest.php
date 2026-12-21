<?php

declare(strict_types=1);

namespace Tests\Feature\Participation;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Groups\ChangeGroupMembership;
use App\Actions\Groups\CreateStudyGroup;
use App\Actions\Groups\DecideGroupInvitation;
use App\Actions\Groups\InviteGroupMember;
use App\Actions\Observation\WithdrawObserverConsent;
use App\Actions\Participation\FreezeRoster;
use App\Jobs\DeliverNotification;
use App\Models\ObservationRequest;
use App\Policies\ObservationPolicy;
use App\Queries\ObservationInbox;
use App\Queries\ParticipantAuthority;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ObservationTest extends TestCase
{
    use ObservationFixtures, RefreshDatabase;

    public function test_all_required_participants_must_agree_and_withdrawal_applies_to_one_arrangement_only(): void
    {
        $guardian = $this->participant('Guardian');
        $learner = $this->participant('Learner');
        $tutor = $this->participant('Host', 'tutor');
        $roster = $this->roster($guardian, [$this->link($guardian, $learner)]);
        $first = $this->arrange($guardian, $roster, $tutor);
        $second = $this->arrange($guardian, $roster, $tutor);
        self::assertFalse($this->allowed($guardian, $first));
        $a = $this->observe($guardian, $first);
        self::assertSame($a->id, $this->observe($guardian, $first)->id);
        $this->accept($a, $learner, $learner);
        self::assertFalse($this->allowed($guardian, $first));
        $this->accept($a, $tutor);
        self::assertTrue($this->allowed($guardian, $first));
        self::assertFalse($this->allowed($guardian, $second));
        $this->accept($this->observe($guardian, $second), $learner, $tutor);
        $before = $first->getAttributes();

        Queue::fake([DeliverNotification::class]);
        $withdraw = app(WithdrawObserverConsent::class);
        $withdraw->execute($learner, $a->id);
        $withdraw->execute($learner, $a->id);
        $authority = app(ParticipantAuthority::class);
        self::assertFalse($authority->permits($guardian, $first, 'observe'));
        self::assertTrue($authority->permits($guardian, $second, 'observe'));
        self::assertTrue($authority->participates($learner, $first));
        self::assertSame($before, $first->refresh()->getAttributes());
        self::assertSame(['accepted', 'accepted', 'withdrawn'], $a->decisions()->pluck('decision')->all());
        self::assertSame(1, DB::table('access_events')->where('action', 'observation.withdrawn')->count());
        Queue::assertPushed(DeliverNotification::class, 2);
        foreach (Queue::pushed(DeliverNotification::class) as $job) {
            $job->handle();
            $job->handle();
        }
        self::assertSame(1, $tutor->notifications()->where('type', 'observation.host')->count());
        self::assertSame(1, $guardian->notifications()->where('type', 'observation.withdrawn')->count());
        self::assertSame([], $guardian->notifications()->where('type', 'observation.withdrawn')->first()->data);
    }

    public function test_participants_answer_only_for_themselves_and_the_observer_sees_no_private_decisions(): void
    {
        $guardian = $this->participant('Guardian');
        $learner = $this->participant('Private learner');
        $this->withoutVite();
        $tutor = $this->participant('Tutor', 'tutor');
        $other = $this->participant('Another guardian');
        $this->link($other, $learner);
        $revision = $this->arrange($guardian, $this->roster($guardian, [$this->link($guardian, $learner)]), $tutor);
        $url = route('observation.request', $revision->id);
        $confirmed = ['confirmed' => true];
        $this->asParticipant($other)->post($url, $confirmed)->assertForbidden();
        $this->asParticipant($guardian)->get('/observation')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('observation/index')->where('observations.data.0.state', 'available'));
        $this->postJson($url, $confirmed + ['overall_observation_status' => 'approved'])->assertUnprocessable();
        $this->post($url, $confirmed)->assertRedirectToRoute('observation.index');
        $request = ObservationRequest::sole();
        self::assertSame(1, app(ObservationInbox::class)->pending($learner));
        self::assertSame(0, app(ObservationInbox::class)->pending($guardian));
        $respond = route('observation.respond', $request->id);
        $accept = $confirmed + ['operation' => 'accept'];
        $this->post($respond, $accept)->assertForbidden();
        $this->asParticipant($other)->post($respond, $accept)->assertForbidden();
        $this->get('/observation')->assertOk()->assertInertia(fn (Assert $page) => $page->where('observations.total', 0));
        $this->asParticipant($learner)->postJson($respond, $accept + ['participant_id' => $tutor->id])->assertUnprocessable();
        $this->postJson($respond, ['operation' => 'accept'])->assertUnprocessable();
        $this->postJson($respond, $confirmed + ['operation' => 'withdraw'])->assertUnprocessable();
        $this->post($respond, $accept)->assertRedirect();
        self::assertSame(0, app(ObservationInbox::class)->pending($learner));
        self::assertSame(1, app(ObservationInbox::class)->pending($tutor));
        $this->asParticipant($other)->post($respond, $confirmed + ['operation' => 'withdraw'])->assertForbidden();
        $this->asParticipant($tutor)->get('/observation')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('observations.data.0.observer', 'Guardian')->where('observations.data.0.operations', ['accept', 'decline']));
        $this->post($respond, $confirmed + ['operation' => 'decline'])->assertRedirect();
        $this->postJson($respond, $accept)->assertUnprocessable();
        self::assertFalse($this->allowed($guardian, $revision));
        $this->asParticipant($guardian)->get('/observation')->assertOk()->assertDontSee('Private learner')->assertInertia(fn (Assert $page) => $page
            ->where('observations.data.0.decision', null)->where('observations.data.0.state', 'declined')
            ->missing('observations.data.0.participants')->missing('observations.data.0.decisions'));
    }

    public function test_cancelled_request_cannot_be_reopened_or_replayed_and_rollbacks_do_not_send_notices(): void
    {
        $guardian = $this->participant();
        $learner = $this->participant();
        $revision = $this->arrange($guardian, $this->roster($guardian, [$this->link($guardian, $learner)]), $this->participant('Tutor', 'tutor'));
        $before = DB::table('jobs')->count();
        DB::beginTransaction();
        $this->observe($guardian, $revision);
        self::assertSame($before + 2, DB::table('jobs')->count());
        DB::rollBack();
        $this->assertDatabaseCount('jobs', $before);
        $this->assertDatabaseCount('observation_requests', 0);
        $request = $this->observe($guardian, $revision);
        $url = route('observation.respond', $request->id);
        $cancel = ['operation' => 'cancel', 'confirmed' => true];
        $this->asParticipant($learner)->post($url, $cancel)->assertForbidden();
        $this->asParticipant($guardian)->post($url, $cancel)->assertRedirect();
        $this->post($url, $cancel)->assertRedirect();
        self::assertSame('cancelled', $this->observe($guardian, $revision)->outcome());
        $this->asParticipant($learner)->postJson($url, ['operation' => 'accept', 'confirmed' => true])->assertUnprocessable();
        self::assertFalse($this->allowed($guardian, $revision));
        $this->assertDatabaseCount('observation_decisions', 0);
    }

    public function test_a_new_family_revision_needs_fresh_consent_and_revoking_any_required_link_removes_access(): void
    {
        $guardian = $this->participant();
        $learner = $this->participant();
        $sibling = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $firstLink = $this->link($guardian, $learner);
        $secondLink = $this->link($guardian, $sibling);
        $draft = $this->roster($guardian, [$firstLink]);
        $original = $this->arrange($guardian, $draft, $tutor);
        $a = $this->observe($guardian, $original);
        $this->accept($a, $learner, $tutor);
        $updated = $this->roster($guardian, [$firstLink, $secondLink], $draft);
        self::assertFalse($this->allowed($guardian, $original));
        self::assertSame('superseded', $a->refresh()->outcome());
        $family = $this->arrange($guardian, $updated, $tutor);
        $b = $this->observe($guardian, $family);
        $this->accept($b, $tutor, $learner);
        self::assertFalse($this->allowed($guardian, $family));
        $this->accept($b, $sibling);
        self::assertTrue($this->allowed($guardian, $family));
        self::assertSame(1, app(ObservationInbox::class)->for($guardian)['total']);
        app(ChangeGuardianLink::class)->execute($sibling, $secondLink, 'revoke');
        self::assertFalse($this->allowed($guardian, $family));
        self::assertSame('superseded', $b->refresh()->outcome());
        $this->asParticipant($learner)->post(route('observation.respond', $b->id), ['confirmed' => true, 'operation' => 'withdraw'])->assertForbidden();
        $this->assertDatabaseCount('observation_decisions', 5);
    }

    public function test_group_observers_need_independent_consent_and_each_learner_counts(): void
    {
        $leader = $this->participant('Leader', 'basic');
        $member = $this->participant('Member', 'basic');
        $guardian = $this->participant('Guardian');
        $second = $this->participant('Second guardian');
        $tutor = $this->participant('Tutor', 'tutor');
        $group = app(CreateStudyGroup::class)->execute($leader, [
            'name' => 'Number practice', 'objective' => 'Learn fractions together', 'grade' => 'gradeNine',
            'subject' => 'subjectMath', 'language' => 'teachEnglish', 'format' => 'formatOnline',
            'area' => null, 'accommodation' => null,
        ]);
        $invite = app(InviteGroupMember::class)->execute($leader, $group->id, $member->mobile);
        app(DecideGroupInvitation::class)->execute($member, $invite->id, 'accept');
        $link = $this->link($guardian, $leader);
        $revision = app(FreezeRoster::class)->execute($leader, 'group', $group->id, $group->refresh()->version, $tutor, [
            $leader->id => $link, $member->id => $this->link($second, $member),
        ]);
        $a = $this->observe($guardian, $revision);
        $b = $this->observe($second, $revision);
        $this->accept($a, $leader, $tutor, $member);
        $this->accept($b, $member, $tutor);
        self::assertTrue($this->allowed($guardian, $revision));
        self::assertFalse($this->allowed($second, $revision));
        $this->accept($b, $leader);
        app(ChangeGuardianLink::class)->execute($leader, $link, 'revoke');
        self::assertFalse($this->allowed($guardian, $revision));
        self::assertTrue($this->allowed($second, $revision));
        app(ChangeGroupMembership::class)->execute($member, $group->id, 'leave', $group->version);
        self::assertFalse($this->allowed($second, $revision));
        self::assertSame('superseded', $b->refresh()->outcome());
    }

    public function test_query_count_is_flat_across_the_page_and_account_changes_invalidate_protected_access(): void
    {
        $guardian = $this->participant();
        $learner = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $roster = $this->roster($guardian, [$this->link($guardian, $learner)]);
        $revision = $this->arrange($guardian, $roster, $tutor);
        $this->accept($this->observe($guardian, $revision), $learner, $tutor);
        $measure = static function (int $count) use ($learner): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $results = app(ObservationInbox::class)->for($learner);
                self::assertCount($count, $results['data']);
                self::assertSame(['approved'], array_values(array_unique(array_column($results['data'], 'state'))));

                return count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        };
        $single = $measure(1);
        for ($i = 1; $i < 10; $i++) {
            $this->accept($this->observe($guardian, $this->arrange($guardian, $roster, $tutor)), $learner, $tutor);
        }
        self::assertSame($single, $measure(10));
        self::assertTrue($this->allowed($guardian, $revision));
        DB::table('users')->where('id', $guardian->id)->increment('session_version');
        self::assertFalse($this->allowed($guardian, $revision));
        self::assertTrue($this->allowed($guardian->refresh(), $revision));
        DB::table('users')->where('id', $tutor->id)->update(['suspended_at' => now()]);
        self::assertFalse($this->allowed($guardian, $revision));
        self::assertSame(['state' => 'unavailable'], app(ObservationInbox::class)->for($guardian)['data'][0]);
        $card = app(ObservationInbox::class)->for($learner)['data'][0];
        self::assertSame(['state', 'requestId', 'revision'], array_keys($card));
        self::assertSame('unavailable', $card['state']);
        app(WithdrawObserverConsent::class)->execute($learner, $card['requestId']);
        DB::table('users')->where('id', $tutor->id)->update(['suspended_at' => null]);
        self::assertFalse(app(ObservationPolicy::class)->allows($guardian, $card['revision']));
    }

    public function test_suspended_observer_cannot_regain_permission_withdrawn_during_suspension(): void
    {
        $guardian = $this->participant('Private observer');
        $learner = $this->participant('Learner');
        $tutor = $this->participant('Tutor', 'tutor');
        $roster = $this->roster($guardian, [$this->link($guardian, $learner)]);
        $revision = $this->arrange($guardian, $roster, $tutor);
        $request = $this->observe($guardian, $revision);
        $this->accept($request, $learner, $tutor);
        $waiting = $this->observe($guardian, $this->arrange($guardian, $roster, $tutor));
        DB::table('users')->where('id', $guardian->id)->update(['suspended_at' => now()]);
        self::assertFalse($this->allowed($guardian, $revision));
        $inbox = app(ObservationInbox::class);
        self::assertSame([['state' => 'unavailable', 'requestId' => $request->id, 'revision' => $revision->id]], $inbox->for($learner)['data']);
        self::assertSame(0, $inbox->pending($learner));
        $this->asParticipant($learner)->postJson(route('observation.respond', $waiting->id), ['operation' => 'accept', 'confirmed' => true])->assertForbidden();
        $url = route('observation.respond', $request->id);
        $withdraw = ['operation' => 'withdraw', 'confirmed' => true];
        $this->asParticipant($this->participant('Other'))->postJson($url, $withdraw)->assertForbidden();
        $this->asParticipant($learner)->postJson($url, $withdraw)->assertRedirect();
        $this->postJson($url, $withdraw)->assertRedirect();
        self::assertSame(0, $inbox->for($learner)['total']);
        self::assertSame(1, DB::table('access_events')->where('action', 'observation.withdrawn')->count());
        DB::table('users')->where('id', $guardian->id)->update(['suspended_at' => null]);
        self::assertFalse($this->allowed($guardian, $revision));
        self::assertTrue(app(ParticipantAuthority::class)->participates($learner, $revision));
    }

    public function test_the_database_rejects_impersonation_and_mutating_recorded_decisions(): void
    {
        $guardian = $this->participant();
        $learner = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $revision = $this->arrange($guardian, $this->roster($guardian, [$this->link($guardian, $learner)]), $tutor);
        $request = $this->observe($guardian, $revision);
        $this->accept($request, $learner);
        $decisions = DB::table('observation_decisions')->where('request_id', $request->id);
        foreach ([
            static fn () => $decisions->insert(['request_id' => $request->id, 'participant_id' => $guardian->id, 'decision' => 'accepted']),
            static fn () => $decisions->insert(['request_id' => $request->id, 'participant_id' => $tutor->id, 'decision' => 'withdrawn']),
            static fn () => $decisions->update(['decision' => 'declined']),
            static fn () => $decisions->delete(),
        ] as $invalid) {
            try {
                DB::transaction($invalid);
                self::fail('Invalid consent history change was permitted.');
            } catch (QueryException) {
                self::assertSame(['accepted'], $request->decisions()->pluck('decision')->all());
            }
        }
    }
}
