<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging;

use App\Actions\Agreements\RespondToAgreement;
use App\Actions\Bookings\SimulateCollection;
use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Groups\DecideGroupInvitation;
use App\Actions\Groups\InviteGroupMember;
use App\Actions\Groups\ReportParticipantConcern;
use App\Actions\Offers\AcceptProposal;
use App\Actions\Offers\AnswerInvitation;
use App\Models\ProfileSubmission;
use App\Policies\ConversationPolicy;
use App\Queries\Bookings\BookingCalendar;
use App\Queries\Messaging\ConversationContexts;
use App\Queries\Offers\ProposalDesk;
use App\Services\Access\AccessAudit;
use Database\Factories\BookingPlanFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Bookings\BookingScenarios;
use Tests\TestCase;

final class ConversationAuthorityTest extends TestCase
{
    use BookingScenarios, ConversationScenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setupWeek();
    }

    public function test_invitation_has_two_current_parties_and_never_confers_administrative_access(): void
    {
        $request = $this->opportunity($this->customer);
        $invitation = $this->invitation($request);
        $contexts = app(ConversationContexts::class);
        self::assertSame([$invitation], array_column($contexts->page($this->tutor)['items'], 'context'));
        $desk = app(ProposalDesk::class)->read($this->customer, $request);
        self::assertSame(['kind' => 'invitation', 'context' => $invitation], $desk['invitations']['items'][0]['messageContext']);
        $thread = $this->openFor($this->customer, 'invitation', $invitation);
        self::assertSame($thread, $this->openFor($this->tutor, 'invitation', $invitation));
        self::assertSame([], $contexts->page($this->customer)['items']);
        $this->postText($this->customer, $thread);
        $this->postText($this->tutor, $thread, 'How about Thursday afternoon?');
        $other = $this->additionalTutor();
        $this->blocked(fn () => $this->openFor($other, 'invitation', $invitation));
        foreach ([$other, $this->participant(), $this->staffReviewer('tutor'), $this->owner] as $stranger) {
            $this->inaccessible($stranger, $thread);
        }
        app(AnswerInvitation::class)->execute($this->tutor, $request, 1, (int) $invitation, 'decline');
        $this->inaccessible($this->customer, $thread);
        $this->inaccessible($this->tutor, $thread);
        $this->assertDatabaseCount('messages', 2);
        $this->assertDatabaseCount('conversation_participants', 2);
    }

    public function test_competing_negotiations_remain_separate_after_hiring_and_confirmation(): void
    {
        $request = $this->opportunity($this->customer);
        $invite = $this->openFor($this->customer, 'invitation', $this->invitation($request));
        $rival = $this->additionalTutor();
        $first = $this->apply($this->tutor, $request);
        $second = $this->apply($rival, $request);
        $desk = app(ProposalDesk::class)->read($rival, $request);
        self::assertSame(['kind' => 'proposal', 'context' => (string) $second], $desk['items'][0]['messageContext']);
        $a = $this->openFor($this->tutor, 'proposal', (string) $first);
        $b = $this->openFor($rival, 'proposal', (string) $second);
        self::assertCount(3, array_unique([$invite, $a, $b]));
        $this->inaccessible($this->tutor, $b);
        $this->inaccessible($rival, $a);
        $this->postText($this->tutor, $a);
        $this->postText($rival, $b);
        app(AcceptProposal::class)->execute($this->customer, $request, 1, $first, 1);
        $policy = app(ConversationPolicy::class);
        foreach ([$a, $b, $invite] as $history) {
            self::assertFalse($policy->lookup($this->customer, $history)->can_send);
            $this->blocked(fn () => $this->postText($this->customer, $history));
        }
        $this->submit($request->refresh(), BookingPlanFactory::make($this->monday, [[2, '09:00']]));
        $this->sign($this->customer, $request);
        $this->sign($this->tutor, $request);
        $booking = $this->confirmed($request);
        $thread = $this->openFor($this->customer, 'booking', $booking);
        $record = $policy->lookup($this->tutor, $thread);
        self::assertSame('individual', $record->kind);
        self::assertSame('/bookings/'.$booking, $record->link);
        $this->assertDatabaseMissing('messages', ['conversation_id' => $record->id]);
        $this->inaccessible($rival, $thread);
        $original = DB::table('agreement_revisions')->sole()->quote;
        $this->postText($this->tutor, $thread, 'Would you agree to 800 ETB?');
        self::assertSame($original, DB::table('agreement_revisions')->sole()->quote);
        self::assertSame('confirmed', $this->booking($booking)->status);
    }

    public function test_stale_sessions_and_suspended_accounts_cannot_create_or_use_a_conversation(): void
    {
        $source = $this->invitation($this->opportunity($this->customer));
        DB::table('users')->where('id', $this->customer->id)->increment('session_version');
        self::assertSame([], app(ConversationContexts::class)->page($this->customer)['items']);
        $this->blocked(fn () => $this->openFor($this->customer, 'invitation', $source));
        $thread = $this->openFor($this->tutor, 'invitation', $source);
        $this->inaccessible($this->customer, $thread);
        $this->postText($this->customer->refresh(), $thread);
        DB::table('users')->where('id', $this->customer->id)->update(['suspended_at' => now()]);
        $this->inaccessible($this->customer, $thread);
        $this->inaccessible($this->tutor, $thread);
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_database_rejects_missing_context_duplicate_threads_and_unrelated_participants(): void
    {
        $invitation = $this->invitation($this->opportunity($this->customer));
        $this->openFor($this->customer, 'invitation', $invitation);
        $id = DB::table('conversations')->sole()->id;
        $stranger = $this->participant();
        foreach ([
            ['23514', fn () => DB::statement('INSERT INTO conversations DEFAULT VALUES')],
            ['23505', fn () => DB::table('conversations')->insert(['invitation_id' => $invitation])],
            ['23514', fn () => DB::table('conversation_participants')->insert(['conversation_id' => $id, 'user_id' => $stranger->id])],
            ['P0001', fn () => DB::table('conversation_participants')->where('user_id', $this->customer->id)->update(['user_id' => $stranger->id])],
            ['P0001', fn () => DB::table('conversations')->where('id', $id)->delete()],
        ] as [$state, $attempt]) {
            try {
                DB::transaction($attempt);
                self::fail('Invalid conversation authority persisted.');
            } catch (QueryException $exception) {
                self::assertSame($state, $exception->getCode());
            }
        }
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_participants', 2);
    }

    public function test_paying_for_an_individual_never_confers_message_access_and_a_revoked_link_blocks_new_reads(): void
    {
        $guardian = $this->participant('Almaz');
        $link = $this->link($guardian, $this->customer);
        $request = $this->opportunity($guardian, ['kind' => 'linked', 'source' => $link]);
        $id = $this->reserve($this->agreed(request: $request));
        $calendar = app(BookingCalendar::class);
        self::assertNull($calendar->inspect($this->customer, $id)['messageContext']);
        $this->blocked(fn () => $this->openFor($this->tutor, 'booking', $id));
        app(SimulateCollection::class)->execute($this->attempt($id)->id, 'synthetic-linked');
        self::assertSame(['kind' => 'booking', 'context' => $id], $calendar->inspect($this->customer, $id)['messageContext']);
        self::assertNull($calendar->inspect($guardian, $id)['messageContext']);
        $this->blocked(fn () => $this->openFor($guardian, 'booking', $id));
        $thread = $this->openFor($this->tutor, 'booking', $id);
        $this->inaccessible($guardian, $thread);
        app(ChangeGuardianLink::class)->execute($guardian, $link, 'revoke');
        $this->inaccessible($this->customer, $thread);
        $this->inaccessible($this->tutor, $thread);
    }

    public function test_family_communication_follows_the_designated_customer_and_the_exact_children(): void
    {
        $guardian = $this->participant('Almaz');
        $sibling = $this->participant('Marta');
        $link = $this->link($guardian, $sibling);
        $plan = $this->roster($guardian, [$this->link($guardian, $this->customer), $link]);
        $request = $this->opportunity($guardian, ['kind' => 'family', 'source' => $plan->id, 'source_version' => $plan->version,
            'grade' => null, 'subject' => null]);
        $booking = $this->confirmed($this->agreed(request: $request));
        $thread = $this->openFor($sibling, 'booking', $booking);
        $this->inaccessible($guardian, $thread);
        $policy = app(ConversationPolicy::class);
        $row = $policy->lookup($this->customer, $thread, true);
        self::assertSame('family', $row->kind);
        self::assertEqualsCanonicalizing([$sibling->id, $this->customer->id, $this->tutor->id], $policy->recipients($row));
        $this->postText($sibling, $thread);
        app(ChangeGuardianLink::class)->execute($guardian, $link, 'revoke');
        $this->inaccessible($sibling, $thread);
    }

    public function test_group_change_retains_only_the_same_memberships_and_private_reporting_is_separate(): void
    {
        [$group,$removed,$other,$thread] = $this->groupChat();
        $this->postText($removed, $thread);
        $policy = app(ConversationPolicy::class);
        $initial = $policy->lookup($other, $thread, true);
        self::assertSame('group', $initial->kind);
        self::assertCount(4, $policy->recipients($initial));
        $new = $this->participant('New member', 'basic');
        $invite = app(InviteGroupMember::class)->execute($this->customer, $group->id, $new->mobile);
        $this->inaccessible($new, $thread);
        app(DecideGroupInvitation::class)->execute($new, $invite->id, 'decline');
        $this->inaccessible($new, $thread);
        $this->removeLearner($group, $removed);
        $this->inaccessible($removed, $thread);
        $current = $policy->lookup($other, $thread, true);
        self::assertNull($current->link);
        $this->postText($other, $thread);
        $concern = app(ReportParticipantConcern::class)->execute($other, $group->id, 'privacy', 'Private issue for review.', (string) Str::uuid());
        foreach ([$other, $this->customer, $this->tutor, $this->staffReviewer('basic'), $this->owner] as $viewer) {
            $this->blocked(fn () => $this->openFor($viewer, 'support', (string) $concern));
        }
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('participant_concerns', 1);
        $this->assertDatabaseCount('messages', 2);
        foreach ([$removed, $new] as $learner) {
            $join = app(InviteGroupMember::class)->execute($this->customer, $group->id, $learner->mobile);
            app(DecideGroupInvitation::class)->execute($learner, $join->id, 'accept');
            $this->inaccessible($learner, $thread);
        }
        self::assertEqualsCanonicalizing([$this->customer->id, $this->tutor->id, $other->id], $policy->recipients($initial));
        $this->assertDatabaseCount('conversation_participants', 4);
        DB::table('reference_values')->where('code', 'teachEnglish')->update(['active' => false]);
        $this->inaccessible($other, $thread);
    }

    public function test_approved_voluntary_lessons_allow_messages_but_professional_revocation_removes_access(): void
    {
        $r = $this->hired();
        app(AccessAudit::class)->record($this->owner, 'demo.voluntary', 'marketplace', $r->id);
        $this->submit($r, BookingPlanFactory::make($this->monday, [[2, '09:00']], free: true));
        $this->sign($this->customer, $r);
        $this->sign($this->tutor, $r);
        $thread = $this->openFor($this->customer, 'booking', $this->reserve($r));
        $this->postText($this->tutor, $thread);
        $this->decideProfile($this->staffReviewer('tutor'), ProfileSubmission::where('kind', 'tutor')->where('status', 'approved')->sole()->id, 'revoked');
        $this->inaccessible($this->tutor, $thread);
        $this->inaccessible($this->customer, $thread);
        $this->assertDatabaseCount('collection_simulations', 0);
    }

    public function test_withdrawing_the_consent_attached_to_the_signed_terms_blocks_the_thread(): void
    {
        $r = $this->hired();
        $action = app(RespondToAgreement::class);
        $action->execute($this->customer, $r, ['operation' => 'share', 'revision' => 0, 'confirmed' => true, 'consent' => 0, 'arrangements' => ['supportText']]);
        $consent = DB::table('agreement_consents')->sole()->id;
        $this->submit($r, ['consent' => $consent] + BookingPlanFactory::make($this->monday, [[2, '09:00']]));
        $this->sign($this->customer, $r);
        $this->sign($this->tutor, $r);
        $thread = $this->openFor($this->customer, 'booking', $this->confirmed($r));
        $action->execute($this->customer, $r, ['operation' => 'revoke', 'revision' => 1, 'consent' => $consent]);
        $this->inaccessible($this->tutor, $thread);
        $this->assertDatabaseCount('messages', 0);
    }
}
