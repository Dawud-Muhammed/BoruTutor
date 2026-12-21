<?php

declare(strict_types=1);

namespace Tests\Feature\Agreements;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Groups\ChangeGroupMembership;
use App\Actions\Groups\CreateStudyGroup;
use App\Actions\Groups\DecideGroupInvitation;
use App\Actions\Groups\InviteGroupMember;
use App\Actions\Offers\AnswerInvitation;
use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Participation\StudyGroupTest;
use Tests\TestCase;

final class AgreementAuthorityTest extends TestCase
{
    use Agreements, RefreshDatabase;

    public function test_selected_offer_and_customer_boundaries_apply_to_every_read_and_signature(): void
    {
        $this->parties();
        $loser = $this->participant('Other', 'tutor');
        $r = $this->opportunity($this->customer, ['private_support' => 'Never disclose this support note']);
        $other = $this->apply($loser, $r, ['schedule' => 'Never disclose the other proposal']);
        $url = '/agreements/'.$r->public_id;
        $this->acting($this->customer)->postJson($url, $this->submission())->assertNotFound();
        $this->hired($r);
        $this->withoutVite();
        $this->get($url)->assertOk()->assertDontSee('Never disclose')->assertDontSee('Tuesday mornings');
        $this->postJson($url.'/read')->assertOk()->assertDontSee('Never disclose')
            ->assertJsonPath('source.schedule', 'Tuesday mornings')->assertJsonPath('source.requestVersion', 1)
            ->assertJsonPath('source.offerVersion', 1)->assertJsonPath('source.proposal',
                DB::table('tutor_hires')->where('request_id', $r->id)->value('proposal_id'));
        foreach ([['proposal' => $other], ['customer_id' => $loser->id], ['tutor_id' => $loser->id], ['payer_id' => $this->tutor->id],
            ['approver' => $loser->id], ['commission' => 0], ['signed' => true], ['unit' => 'invalid'], ['amount' => '0'], ['voluntary' => true],
            ['amount' => '800.001'], ['per_person' => true], ['net' => 500], ['terms' => []], ['revision' => '1'], ['consent' => null]] as $forged) {
            $this->postJson($url, $forged + $this->submission())->assertUnprocessable();
        }
        $this->postJson($url, $this->submission())->assertOk();
        foreach ([$loser, $this->participant('Stranger')] as $outsider) {
            $this->acting($outsider)->get($url)->assertNotFound();
            $this->postJson($url.'/read')->assertNotFound();
            $this->postJson('/agreements/read')->assertOk()->assertJsonCount(0, 'items');
            $this->postJson($url.'/accept', $this->confirmation())->assertNotFound();
        }
        foreach ([$this->owner, User::where('category', 'staff')->firstOrFail()] as $privileged) {
            $this->acting($privileged)->postJson($url.'/read')->assertForbidden();
            $this->postJson($url.'/accept', $this->confirmation())->assertForbidden();
        }
        foreach ([$this->customer, $this->tutor] as $actor) {
            $this->acting($actor)->postJson($url.'/accept', ['side' => $actor === $this->customer ? 'tutor' : 'customer'] + $this->confirmation())->assertUnprocessable();
            $this->postJson($url, ['operation' => 'accept'] + $this->confirmation())->assertUnprocessable();
            $this->postJson($url.'/accept', ['confirmed' => false] + $this->confirmation())->assertUnprocessable();
        }
        $this->withHeader('X-Profile-Scope', (string) $this->customer->id)->postJson($url.'/read')->assertForbidden();
        $this->assertDatabaseCount('agreement_acceptances', 0);
    }

    public function test_suspension_or_expired_account_authority_cannot_complete_the_other_signature(): void
    {
        $this->parties();
        $r = $this->hired();
        $this->submit($r);
        $this->sign($this->tutor, $r);
        $url = '/agreements/'.$r->public_id;
        User::whereKey($this->tutor->id)->update(['suspended_at' => now()]);
        $this->acting($this->customer)->postJson($url.'/accept', $this->confirmation())->assertConflict();
        $this->postJson($url.'/read')->assertConflict();
        $this->postJson('/agreements/read')->assertJsonCount(0, 'items');
        User::whereKey($this->tutor->id)->update(['suspended_at' => null]);
        User::whereKey($this->customer->id)->increment('session_version');
        try {
            $this->sign($this->customer, $r);
            self::fail('The account changed after the session was issued.');
        } catch (HttpException $error) {
            self::assertSame(403, $error->getStatusCode());
        }
        $this->assertDatabaseCount('agreement_acceptances', 1);
        $this->assertDatabaseCount('agreement_finalizations', 0);
    }

    public function test_direct_hire_password_confirmation_returns_to_get_without_replaying_acceptance(): void
    {
        $this->parties();
        $r = $this->opportunity($this->customer, ['target' => MemberProfile::findOrFail($this->tutor->id)->public_id]);
        app(AnswerInvitation::class)->execute($this->tutor, $r, 1, DB::table('tutor_invitations')->sole()->id, 'accept');
        $this->hired($r);
        $this->submit($r);
        self::assertTrue($this->desk($r)['source']['direct']);
        $url = '/agreements/'.$r->public_id;
        $this->withoutVite();
        $this->acting($this->customer)->withSession(['auth.password_confirmed_at' => 0]);
        $this->postJson($url.'/accept', $this->confirmation())->assertStatus(423);
        $this->get($url.'/review')->assertRedirect(route('password.confirm'));
        $this->get(route('password.confirm'))->assertOk()->assertSessionHas('url.intended', $url.'/review');
        $this->submit($r, ['revision' => 1], $this->tutor);
        $this->acting($this->customer)->get($url.'/review')->assertOk();
        $this->postJson($url.'/accept', $this->confirmation())->assertConflict();
        $this->assertDatabaseCount('agreement_acceptances', 0);
    }

    public function test_linked_learner_not_guardian_controls_the_individual_agreement(): void
    {
        $this->parties();
        $payer = $this->participant('Almaz');
        $link = $this->link($payer, $this->customer);
        $r = $this->hired($this->opportunity($payer, ['kind' => 'linked', 'source' => $link]));
        $this->submit($r);
        $source = $this->desk($r)['source'];
        self::assertSame(['Hana', 'Almaz', 'Hana'], [$source['customer'], $source['payer'], $source['approver']]);
        $url = '/agreements/'.$r->public_id;
        $this->acting($payer)->postJson($url.'/accept', $this->confirmation())->assertNotFound();
        $this->sign($this->customer, $r);
        app(ChangeGuardianLink::class)->execute($payer, $link, 'revoke');
        $this->acting($this->tutor)->postJson($url.'/accept', $this->confirmation())->assertConflict();
        $this->postJson($url.'/read')->assertConflict();
        $this->postJson('/agreements/read')->assertJsonCount(0, 'items');
        $this->assertDatabaseCount('agreement_acceptances', 1);
    }

    public function test_family_uses_the_named_customer_and_the_same_frozen_roster_across_revisions(): void
    {
        $this->parties();
        $guardian = $this->participant('Almaz');
        $other = $this->participant('Sibling');
        $plan = $this->roster($guardian, [$this->link($guardian, $this->customer), $this->link($guardian, $other)]);
        $r = $this->hired($this->opportunity($guardian, ['kind' => 'family', 'source' => $plan->id, 'source_version' => $plan->version, 'grade' => null, 'subject' => null]));
        $this->submit($r);
        $this->submit($r, ['revision' => 1], $this->tutor);
        $this->assertDatabaseCount('participation_revisions', 1);
        $this->assertDatabaseCount('participation_members', 2);
        $this->assertDatabaseHas('participation_revisions', ['payer_id' => $guardian->id, 'customer_id' => $this->customer->id,
            'tutor_id' => $this->tutor->id, 'family_roster_id' => $plan->id, 'version' => $plan->version]);
        $url = '/agreements/'.$r->public_id;
        $this->acting($other)->postJson($url.'/read')->assertNotFound();
        $this->acting($guardian)->postJson($url.'/accept', $this->confirmation(2))->assertNotFound();
        $this->acting($this->tutor)->postJson($url.'/read')->assertOk()->assertDontSee('Sibling')
            ->assertJsonCount(2, 'source.learners')->assertJsonPath('history.0.quote.total', 80000);
        $this->sign($this->customer, $r, 2);
        $this->sign($this->tutor, $r, 2);
        $this->assertDatabaseCount('agreement_finalizations', 1);
        $this->assertDatabaseCount('observation_requests', 0);
    }

    public function test_group_member_cannot_replace_the_leader_or_change_the_sealed_roster(): void
    {
        $this->parties();
        $this->customer = $this->participant('Sami', 'basic');
        $member = $this->participant('Marta', 'basic');
        $group = app(CreateStudyGroup::class)->execute($this->customer, StudyGroupTest::DRAFT);
        $invite = app(InviteGroupMember::class)->execute($this->customer, $group->id, $member->mobile);
        app(DecideGroupInvitation::class)->execute($member, $invite->id, 'accept');
        $version = $group->refresh()->version;
        $r = $this->hired($this->opportunity($this->customer, ['kind' => 'group', 'source' => $group->id, 'source_version' => $version, 'subject' => null, 'grade' => null]));
        $this->submit($r);
        $this->sign($this->tutor, $r);
        $url = '/agreements/'.$r->public_id;
        $this->acting($member)->postJson($url.'/accept', $this->confirmation())->assertNotFound();
        $this->assertDatabaseHas('participation_revisions', ['payer_id' => $this->customer->id, 'customer_id' => $this->customer->id,
            'study_group_id' => $group->id, 'version' => $version]);
        app(ChangeGroupMembership::class)->execute($member, $group->id, 'leave', $version);
        $this->acting($this->customer)->postJson($url.'/accept', $this->confirmation())->assertConflict();
        $this->postJson($url, $this->submission(1))->assertConflict();
        $this->assertDatabaseCount('agreement_finalizations', 0);
    }
}
