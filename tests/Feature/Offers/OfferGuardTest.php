<?php

declare(strict_types=1);

namespace Tests\Feature\Offers;

use App\Actions\Offers\AcceptProposal;
use App\Actions\Offers\InviteTutor;
use App\Actions\Requests\CloseTutoringRequest;
use App\Actions\Requests\SaveTutoringRequest;
use App\Models\MemberProfile;
use App\Models\ProfileSubmission;
use App\Models\User;
use App\Queries\Offers\ProposalDesk;
use App\Services\Offers\OfferTerms;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\OfferFixtures;
use Tests\TestCase;

final class OfferGuardTest extends TestCase
{
    use OfferFixtures,RefreshDatabase;

    public function test_terms_round_once_for_the_roster_and_period_not_per_minute_or_per_learner(): void
    {
        self::assertSame(5, OfferTerms::total($this->offer(['amount' => '0.01', 'per_person' => true]), 3));
        self::assertSame(2, OfferTerms::total($this->offer(['amount' => '0.01']), 3));
        self::assertSame(320000, OfferTerms::total($this->offer(['unit' => 'month', 'sessions' => 12, 'frequency' => 3, 'per_person' => true, 'amount' => '800']), 4));
        self::assertSame(100000, OfferTerms::total($this->offer(['unit' => 'week', 'sessions' => 3, 'frequency' => 3, 'amount' => '1000']), 4));
    }

    public function test_preview_and_submission_reject_forgery_injection_wrong_terms_and_unverified_users(): void
    {
        $owner = $this->participant();
        $tutor = $this->participant('Professional', 'tutor');
        $member = $this->participant('Learner', 'basic');
        $r = $this->opportunity($owner, ['support' => ['supportCaptions']]);
        $url = '/requests/'.$r->public_id.'/offers';
        $valid = $this->offer(['support' => ['supportCaptions']]) + ['operation' => 'offer', 'proposal' => null, 'revision' => 1, 'version' => 0];
        $this->asParticipant($member)->withHeader('X-Profile-Scope', (string) $member->id);
        $this->postJson($url.'/read')->assertNotFound();
        $this->postJson($url, $valid)->assertConflict();
        $this->postJson($url.'/preview', $valid)->assertConflict();
        $this->asParticipant($tutor)->withHeader('X-Profile-Scope', (string) $tutor->id);
        foreach ([['tutor_id' => $member->id], ['customer_id' => $owner->id], ['side' => 'customer'], ['amount' => 42], ['amount' => '-7'], ['amount' => '1.239'], ['amount' => '0'], ['unit' => 'week', 'sessions' => 2], ['sessions' => 0], ['message' => 'email at bogus@example.test'], ['approach' => '<script>alert(0)</script>'], ['schedule' => 'https://example.test'], ['support' => []], ['format' => 'formatInPerson'], ['per_person' => true]] as $changes) {
            $this->postJson($url, $changes + $valid)->assertUnprocessable();
        }
        $this->postJson($url.'/preview', $valid)->assertOk()->assertExactJson(['total' => 60000]);
        $this->assertDatabaseCount('tutor_proposals', 0);
        $this->postJson($url, $valid)->assertOk();
        $this->postJson($url, $valid)->assertConflict();
        $this->assertDatabaseCount('proposal_offers', 1);
        $id = DB::table('tutor_proposals')->sole()->id;
        $hire = ['revision' => 1, 'proposal' => $id, 'version' => 1, 'operation' => 'hire'];
        $this->postJson($url, $hire + ['confirmed' => true])->assertForbidden();
        $this->asParticipant($owner)->withHeader('X-Profile-Scope', (string) $owner->id);
        $this->postJson($url, $hire)->assertUnprocessable();
        $this->postJson($url, $hire + ['confirmed' => false])->assertUnprocessable();
        $this->assertDatabaseCount('tutor_hires', 0);
    }

    public function test_only_the_eligible_recipient_can_open_an_invitation_and_submit_after_rechecking_eligibility(): void
    {
        $owner = $this->participant('Owner', 'tutor');
        $recipient = $this->participant('Recipient', 'tutor');
        $other = $this->participant('Other', 'tutor');
        $r = $this->opportunity($owner);
        $target = MemberProfile::findOrFail($recipient->id)->public_id;
        $url = '/requests/'.$r->public_id.'/offers';
        $invite = ['operation' => 'invite', 'revision' => 1, 'tutor' => $target, 'note' => 'Invitation words'];
        $this->asParticipant($owner)->withHeader('X-Profile-Scope', (string) $owner->id);
        $this->postJson($url, ['tutor' => MemberProfile::findOrFail($owner->id)->public_id] + $invite)->assertConflict();
        $this->postJson($url, ['note' => 'Call 0911 333 333'] + $invite)->assertUnprocessable();
        $this->postJson($url, $invite)->assertOk();
        self::assertStringNotContainsString('Invitation words', DB::table('tutor_invitations')->sole()->note);
        $accept = ['operation' => 'accept', 'revision' => 1, 'invitation' => DB::table('tutor_invitations')->sole()->id];
        $this->asParticipant($other)->withHeader('X-Profile-Scope', (string) $other->id);
        $this->postJson($url, $accept)->assertNotFound();
        $this->postJson($url, $invite)->assertForbidden();
        $this->postJson($url.'/read')->assertOk()->assertDontSee('Invitation words');
        MemberProfile::whereKey($recipient->id)->update(['published' => false]);
        $this->asParticipant($recipient)->withHeader('X-Profile-Scope', (string) $recipient->id);
        $this->postJson($url, $accept)->assertConflict();
        $this->postJson($url, $this->offer() + ['operation' => 'offer', 'proposal' => null, 'revision' => 1, 'version' => 0])->assertConflict();
        $this->assertDatabaseCount('tutor_proposals', 0);
    }

    public function test_pending_revoked_suspended_self_closed_and_incompatible_submissions_are_refused(): void
    {
        $owner = $this->participant();
        $tutor = $this->participant('Valid', 'tutor');
        $pending = $this->participant('Pending');
        $this->tutor($pending);
        $this->attachEvidence($pending);
        $this->submitProfile($pending, 'tutor');
        $open = $this->opportunity($owner);
        $this->refused(fn () => $this->apply($pending, $open));
        $self = $this->opportunity($tutor);
        $this->refused(fn () => $this->apply($tutor, $self));
        foreach ([['grade' => 'gradeEleven'], ['language' => 'teachAmharic'], ['format' => 'formatInPerson', 'area' => 'areaAirport']] as $changes) {
            $r = $this->opportunity($owner, $changes);
            $this->refused(fn () => $this->apply($tutor, $r, ['format' => $changes['format'] ?? 'formatOnline']));
        }
        $close = $this->opportunity($owner);
        app(CloseTutoringRequest::class)->execute($owner, $close->public_id, $close->version, 'closed');
        $this->refused(fn () => $this->apply($tutor, $close));
        User::whereKey($tutor->id)->update(['suspended_at' => now()]);
        $this->refused(fn () => $this->apply($tutor, $open), 403);
        User::whereKey($tutor->id)->update(['suspended_at' => null]);
        $this->decideProfile($this->staffReviewer('tutor'), ProfileSubmission::where('kind', 'tutor')->where('status', 'approved')->sole()->id, 'revoked');
        $this->refused(fn () => $this->apply($tutor, $open));
        $this->assertDatabaseCount('tutor_proposals', 0);
    }

    public function test_linked_guardian_can_fund_but_cannot_read_counter_or_select_for_the_customer(): void
    {
        $guardian = $this->participant('Guardian');
        $learner = $this->participant('Student');
        $tutor = $this->participant('Tutor', 'tutor');
        $link = $this->link($guardian, $learner);
        $r = $this->opportunity($guardian, ['kind' => 'linked', 'source' => $link]);
        $proposal = $this->apply($tutor, $r);
        self::assertSame($guardian->id, $r->payer_id);
        self::assertSame($learner->id, $r->customer_id);
        $desk = app(ProposalDesk::class);
        $this->refused(fn () => $desk->read($guardian, $r), 404);
        $this->refused(fn () => app(AcceptProposal::class)->execute($guardian, $r, 1, $proposal, 1), 403);
        $url = '/requests/'.$r->public_id.'/offers';
        $this->asParticipant($guardian)->withHeader('X-Profile-Scope', (string) $guardian->id)
            ->postJson($url, $this->offer() + ['operation' => 'offer', 'proposal' => $proposal, 'revision' => 1, 'version' => 1])->assertNotFound();
        self::assertSame('Guardian', $desk->read($learner, $r)['request']['payer']);
        self::assertArrayNotHasKey('customer', $desk->read($tutor, $r)['request']);
    }

    private function refused(callable $attempt, int $expected = 409): void
    {
        try {
            $attempt();
            self::fail('Expected refusal.');
        } catch (HttpException $error) {
            self::assertSame($expected, $error->getStatusCode());
        }
    }

    public function test_material_request_change_requires_tutor_renewal_before_selection(): void
    {
        $owner = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $r = $this->opportunity($owner);
        $id = $this->apply($tutor, $r);
        $r = app(SaveTutoringRequest::class)->execute($owner,
            $this->requestData(['grade' => 'gradeNine', 'language' => 'teachEnglish', 'amount' => '520']), $r->public_id, $r->version);
        self::assertTrue(app(ProposalDesk::class)->read($owner, $r)['items'][0]['stale']);
        $url = '/requests/'.$r->public_id.'/offers';
        $this->asParticipant($owner)->withHeader('X-Profile-Scope', (string) $owner->id);
        $hire = ['revision' => 2, 'proposal' => $id, 'version' => 1, 'operation' => 'hire', 'confirmed' => true];
        $this->postJson($url, $hire)->assertConflict();
        $this->asParticipant($tutor)->withHeader('X-Profile-Scope', (string) $tutor->id);
        $this->postJson($url, $this->offer() + ['operation' => 'offer', 'proposal' => $id, 'revision' => 2, 'version' => 1])->assertOk();
        $this->asParticipant($owner)->withHeader('X-Profile-Scope', (string) $owner->id);
        $this->postJson($url, ['version' => 2] + $hire)->assertOk();
        $this->assertDatabaseHas('tutor_hires', ['request_version' => 2, 'proposal_id' => $id]);
    }

    public function test_failed_second_delivery_rolls_back_the_first_job_audit_selection_and_both_proposals(): void
    {
        $owner = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $r = $this->opportunity($owner);
        $invitation = app(InviteTutor::class)->execute($owner, $r, 1, MemberProfile::findOrFail($tutor->id)->public_id);
        $id = $this->apply($tutor, $r);
        $this->apply($this->participant('Other', 'tutor'), $r);
        $jobs = DB::table('jobs')->count();
        DB::unprepared(<<<'SQL'
            CREATE TEMP SEQUENCE delivery_attempt;
            CREATE FUNCTION pg_temp.fail_delivery() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
              IF nextval('pg_temp.delivery_attempt')>1 THEN RAISE EXCEPTION 'injected delivery failure'; END IF;
              RETURN NEW;
            END
            $$;
            CREATE TRIGGER fail_delivery BEFORE INSERT ON jobs FOR EACH ROW EXECUTE FUNCTION pg_temp.fail_delivery();
            SQL);
        try {
            app(AcceptProposal::class)->execute($owner, $r, 1, $id, 1);
            self::fail('Expected delivery to fail');
        } catch (QueryException $error) {
            self::assertSame('P0001', $error->getCode());
        } finally {
            DB::unprepared('DROP TRIGGER fail_delivery ON jobs');
        }
        $this->assertDatabaseCount('tutor_hires', 0);
        $this->assertDatabaseHas('tutor_invitations', ['id' => $invitation, 'status' => 'accepted']);
        $this->assertDatabaseCount('jobs', $jobs);
        $this->assertDatabaseMissing('access_events', ['action' => 'request.hired']);
        self::assertSame(2, DB::table('tutor_proposals')->where('status', 'active')->count());
        self::assertSame('open', $r->refresh()->status);
        app(AcceptProposal::class)->execute($owner, $r, 1, $id, 1);
        $this->assertDatabaseCount('tutor_hires', 1);
    }
}
