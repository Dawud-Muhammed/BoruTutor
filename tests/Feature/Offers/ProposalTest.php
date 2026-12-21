<?php

declare(strict_types=1);

namespace Tests\Feature\Offers;

use App\Actions\Offers\AcceptProposal;
use App\Actions\Offers\AnswerInvitation;
use App\Actions\Offers\InviteTutor;
use App\Actions\Offers\ManageProposal;
use App\Actions\Offers\SubmitOffer;
use App\Actions\Requests\SaveTutoringRequest;
use App\Enums\AccountCategory;
use App\Jobs\DeliverNotification;
use App\Models\MemberProfile;
use App\Models\User;
use App\Queries\Offers\ProposalDesk;
use App\Queries\Requests\RequestEditor;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\OfferFixtures;
use Tests\TestCase;

final class ProposalTest extends TestCase
{
    use OfferFixtures,RefreshDatabase;

    public function test_customer_can_compare_two_private_offers_but_each_tutor_can_only_read_their_own(): void
    {
        $customer = $this->participant('Customer');
        $first = $this->participant('First', 'tutor');
        $second = $this->participant('Second', 'tutor');
        $r = $this->opportunity($customer);
        $a = $this->apply($first, $r, ['message' => 'My private response']);
        $b = $this->apply($second, $r, ['message' => 'Competing introduction', 'unit' => 'session', 'amount' => '550']);
        $manage = app(ManageProposal::class);
        $manage->execute($customer, $r, 1, $a, 1, 'shortlist');
        $manage->execute($customer, $r, 1, $a, 1, 'shortlist');
        $desk = app(ProposalDesk::class);
        $view = $desk->read($customer, $r, ['compare' => [$a, $b], 'sort' => 'oldest']);
        self::assertSame(2, $view['total']);
        self::assertSame([60000, 55000], array_column(array_column($view['items'], 'current'), 'total'));
        self::assertSame('Mathematics', $view['items'][0]['profile']['qualifications'][0]['title']);
        self::assertSame(1, $desk->read($customer, $r, ['shortlist' => true])['total']);
        self::assertSame(1, DB::table('access_events')->where('action', 'request.shortlisted')->count());
        self::assertStringNotContainsString('Competing introduction', DB::table('proposal_offers')->get()->toJson());
        $url = '/requests/'.$r->public_id;
        $this->withoutVite();
        $this->asParticipant($first)->get($url.'/proposals')->assertOk()->assertDontSee('My private response');
        $this->asParticipant($first)->withHeader('X-Profile-Scope', (string) $first->id)
            ->postJson($url.'/offers/read')->assertOk()->assertJsonPath('total', 1)
            ->assertDontSee('Competing introduction')->assertDontSee('shortlisted')->assertDontSee($customer->name)
            ->assertSee('My private response')->assertDontSee('evidence_uuid')->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson($url.'/offers/read', ['compare' => [$b]])->assertForbidden();
        $this->postJson($url.'/offers', ['operation' => 'withdraw', 'revision' => 1, 'proposal' => $b, 'version' => 1])->assertNotFound();
        $this->postJson($url.'/offers', ['operation' => 'shortlist', 'revision' => 1, 'proposal' => $b, 'version' => 1])->assertForbidden();
        $this->asParticipant($customer)->postJson($url.'/offers/read')->assertForbidden();
        foreach ([AccountCategory::Staff, AccountCategory::Owner] as $category) {
            $admin = User::factory()->withTwoFactor()->create(['category' => $category]);
            $this->asParticipant($admin)->withHeader('X-Profile-Scope', (string) $admin->id)->postJson($url.'/offers/read')->assertForbidden();
        }
    }

    public function test_a_customer_counter_requires_tutor_response_and_selection_keeps_exact_revision(): void
    {
        $customer = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $r = $this->opportunity($customer);
        $proposal = $this->apply($tutor, $r);
        $submit = app(SubmitOffer::class);
        $hire = app(AcceptProposal::class);
        $terms = $this->offer(['amount' => '350']);
        $submit->execute($customer, $r, 1, $proposal, 1, $terms);
        foreach ([1, 2] as $version) {
            $this->assertConflict(fn () => $hire->execute($customer, $r, 1, $proposal, $version));
        }
        $submit->execute($tutor, $r, 1, $proposal, 2, $terms);
        $view = app(ProposalDesk::class)->read($customer, $r);
        $history = $view['items'][0]['history'];
        self::assertMatchesRegularExpression('/T.+Z$/', $history[0]['date']);
        self::assertSame([3, 2, 1], array_column($history, 'version'));
        self::assertSame(['tutor', 'customer', 'tutor'], array_column($history, 'side'));
        self::assertSame([52500, 52500, 60000], array_column($history, 'total'));
        Queue::fake([DeliverNotification::class]);
        $hire->execute($customer, $r, 1, $proposal, 3);
        $hire->execute($customer, $r, 1, $proposal, 3);
        $this->assertDatabaseCount('tutor_hires', 1);
        $this->assertDatabaseHas('tutor_hires', ['offer_id' => DB::table('proposal_offers')->where('version', 3)->value('id')]);
        Queue::assertPushed(DeliverNotification::class, 2);
        foreach (Queue::pushed(DeliverNotification::class) as $job) {
            $job->handle();
            $job->handle();
        }
        self::assertSame(2, DB::table('notifications')->where('type', 'request.hired')->count());
        self::assertTrue(app(ProposalDesk::class)->read($tutor, $r)['selected']);
        self::assertSame('hired', $r->refresh()->status);
        $this->assertConflict(fn () => $submit->execute($tutor, $r, 1, $proposal, 3, $terms));
        $this->expectException(QueryException::class);
        DB::table('proposal_offers')->where('version', 2)->update(['amount_santim' => 5]);
    }

    public function test_direct_selection_requires_target_response_and_the_same_hire_operation(): void
    {
        $customer = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $other = $this->participant('Other', 'tutor');
        $r = $this->opportunity($customer, ['target' => MemberProfile::findOrFail($tutor->id)->public_id]);
        $this->assertConflict(fn () => $this->apply($tutor, $r));
        $this->assertConflict(fn () => $this->apply($other, $r));
        $this->asParticipant($other)->get('/requests/'.$r->public_id.'/proposals')->assertNotFound();
        $invitation = DB::table('tutor_invitations')->sole();
        $inbox = app(ProposalDesk::class)->read($tutor, $r);
        self::assertMatchesRegularExpression('/T.+Z$/', $inbox['invitations']['items'][0]['date']);
        self::assertSame(['supportCaptions'], $inbox['profile']->support);
        app(AnswerInvitation::class)->execute($tutor, $r, 1, $invitation->id, 'accept');
        $proposal = $this->apply($tutor, $r);
        app(AcceptProposal::class)->execute($customer, $r, 1, $proposal, 1);
        $this->assertDatabaseHas('tutor_hires', ['request_id' => $r->id, 'tutor_id' => $tutor->id]);
        $this->assertDatabaseHas('tutor_invitations', ['id' => $invitation->id, 'proposal_id' => $proposal, 'status' => 'closed']);
    }

    public function test_invitation_replay_cancellation_and_existing_applicant(): void
    {
        $customer = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $other = $this->participant('Other', 'tutor');
        $r = $this->opportunity($customer);
        $target = MemberProfile::findOrFail($tutor->id)->public_id;
        $invite = app(InviteTutor::class);
        $answer = app(AnswerInvitation::class);
        Queue::fake([DeliverNotification::class]);
        $id = $invite->execute($customer, $r, 1, $target, 'Invitation note');
        self::assertSame($id, $invite->execute($customer, $r, 1, $target));
        self::assertSame([], app(ProposalDesk::class)->read($other, $r)['invitations']['items']);
        $answer->execute($customer, $r, 1, $id, 'cancel');
        $this->assertConflict(fn () => $answer->execute($tutor, $r, 1, $id, 'accept'));
        $proposal = $this->apply($tutor, $r);
        $next = $invite->execute($customer, $r, 1, $target);
        // A replacement invitation cannot revive the cancelled invitation's queued notice.
        foreach (Queue::pushed(DeliverNotification::class) as $job) {
            $job->handle();
            $job->handle();
        }
        self::assertSame(1, DB::table('notifications')->where('type', 'request.invited')->count());
        $answer->execute($tutor, $r, 1, $next, 'accept');
        $this->assertDatabaseHas('tutor_invitations', ['id' => $next, 'proposal_id' => $proposal]);
        $this->assertConflict(fn () => $this->apply($tutor, $r));
        $this->assertDatabaseCount('tutor_proposals', 1);
    }

    public function test_a_direct_edit_cannot_reinvite_after_a_decline_or_withdrawal(): void
    {
        $customer = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $target = MemberProfile::findOrFail($tutor->id)->public_id;
        foreach (['decline' => $customer, 'withdraw' => $tutor] as $decision => $actor) {
            $r = $this->opportunity($customer, ['target' => $target]);
            $invite = DB::table('tutor_invitations')->where('request_id', $r->id)->sole();
            app(AnswerInvitation::class)->execute($tutor, $r, 1, $invite->id, 'accept');
            $proposal = $this->apply($tutor, $r);
            app(ManageProposal::class)->execute($actor, $r, 1, $proposal, 1, $decision);
            $record = app(RequestEditor::class)->read($customer, $r->public_id)['record'];
            self::assertFalse($record['canEdit']);
            self::assertSame($decision === 'decline' ? 'declined' : 'withdrawn', $record['endedProposal']);
            $edit = $this->requestData(['target' => $target, 'grade' => 'gradeNine', 'language' => 'teachEnglish', 'amount' => '510']);
            $this->assertConflict(fn () => app(SaveTutoringRequest::class)->execute($customer, $edit, $r->public_id, $r->version));
            self::assertSame(1, $r->refresh()->revision);
            $this->assertDatabaseMissing('request_revisions', ['request_id' => $r->id, 'revision' => 2]);
            $this->assertDatabaseHas('tutor_invitations', ['id' => $invite->id, 'status' => 'closed']);
            $this->assertDatabaseMissing('tutor_invitations', ['request_id' => $r->id, 'status' => 'pending']);
        }
    }

    public function test_withdrawal_closes_a_public_invitation_and_excludes_only_that_tutor(): void
    {
        $customer = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $other = $this->participant('Other', 'tutor');
        $r = $this->opportunity($customer);
        $proposal = $this->apply($tutor, $r);
        $target = MemberProfile::findOrFail($tutor->id)->public_id;
        $invite = app(InviteTutor::class);
        $id = $invite->execute($customer, $r, 1, $target);
        app(ManageProposal::class)->execute($tutor, $r, 1, $proposal, 1, 'withdraw');
        $this->assertDatabaseHas('tutor_invitations', ['id' => $id, 'status' => 'closed']);
        $this->assertConflict(fn () => $invite->execute($customer, $r, 1, $target));
        $this->assertConflict(fn () => app(AnswerInvitation::class)->execute($tutor, $r, 1, $id, 'accept'));
        $desk = app(ProposalDesk::class)->read($customer, $r);
        self::assertSame('open', $desk['status']);
        self::assertSame([MemberProfile::findOrFail($other->id)->public_id], array_column($desk['eligible'], 'id'));
    }

    private function assertConflict(callable $operation): void
    {
        try {
            $operation();
            self::fail('Expected a conflict.');
        } catch (HttpException $e) {
            self::assertSame(409, $e->getStatusCode());
        }
    }
}
