<?php

declare(strict_types=1);

namespace Tests\Feature\Requests;

use App\Actions\Family\ChangeGuardianLink;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\MemberProfile;
use App\Models\TutoringRequest;
use App\Models\User;
use App\Queries\Requests\RequestAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Participation\ObservationFixtures;
use Tests\Support\RequestFixtures;
use Tests\TestCase;

final class TutoringHttpTest extends TestCase
{
    use ObservationFixtures,RefreshDatabase,RequestFixtures;

    private function member(User $user): static
    {
        return $this->asParticipant($user)->withHeader('X-Profile-Scope', (string) $user->id);
    }

    private function page(string $uri): TestResponse
    {
        return $this->get($uri, ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])->assertOk();
    }

    public function test_profile_scope_draft_confirmation_edit_retries_and_conflicts(): void
    {
        $user = $this->participant();
        $terms = $this->requestData(['amount' => null, 'brief' => null, 'private_support' => 'My private notes']);
        $this->asParticipant($user)->postJson('/requests', ['terms' => $terms])->assertForbidden();
        $url = '/requests/'.$this->member($user)->postJson('/requests', ['terms' => $terms])->assertOk()->assertJsonPath('status', 'draft')->json('id');
        $this->postJson('/requests', ['terms' => [...$terms, 'amount' => '22.00']])->assertConflict();
        $this->page($url)->assertJsonPath('props.record.data.private_support', 'My private notes')->assertJsonPath('props.record.status', 'draft');
        $this->page('/requests')->assertJsonPath('props.summary.draft', 1)->assertDontSee('My private notes');
        $change = ['terms' => $this->requestData(), 'version' => 1, 'confirmed' => true];
        $this->putJson($url, $change)->assertOk()->assertJsonPath('version', 2);
        $this->putJson($url, $change)->assertOk()->assertJsonPath('version', 2);
        $this->putJson($url, [...$change, 'terms' => $this->requestData()])->assertConflict();
        $publish = ['status' => 'open', 'version' => 2];
        $this->postJson($url.'/transition', $publish)->assertUnprocessable();
        $this->postJson($url.'/transition', $publish + ['confirmed' => true])->assertOk()->assertJsonPath('status', 'open');
        $this->page($url)->assertJsonCount(1, 'props.history')->assertJsonPath('props.record.revision', 2);
        $this->assertDatabaseCount('tutoring_requests', 1);
        $this->assertDatabaseCount('request_revisions', 2);
        $this->member($this->participant())->get($url)->assertNotFound();
        $this->putJson($url, [...$change, 'version' => 3])->assertForbidden();
        $this->postJson($url.'/transition', ['status' => 'withdrawn', 'version' => 3, 'confirmed' => true])->assertForbidden();
        $this->page('/requests')->assertJsonPath('props.requests.total', 0);
    }

    public function test_invalid_nested_input_uses_localizable_keys_and_retains_no_private_flash(): void
    {
        $this->member($this->participant())->postJson('/requests', ['terms' => $this->requestData(['brief' => 'Send details to test@example.com', 'amount' => '2.333', 'end' => '16:05'])])
            ->assertUnprocessable()->assertJsonPath('errors.brief.0', 'rqPrivacy')->assertJsonPath('errors.amount.0', 'rqInvalid')
            ->assertJsonPath('errors.end.0', 'rqInterval')->assertDontSee('test@example.com')->assertSessionMissing('_old_input.terms');
        $this->postJson('/requests', ['terms' => $this->requestData(), 'creator_id' => 1])->assertUnprocessable();
        $this->assertDatabaseCount('tutoring_requests', 0);
    }

    public function test_direct_creation_rechecks_exact_tutor_and_never_grants_management_or_public_visibility(): void
    {
        $owner = $this->participant();
        $tutor = $this->participant('Teacher', 'tutor');
        $target = MemberProfile::findOrFail($tutor->id)->public_id;
        $this->member($owner);
        $this->page('/requests/create?tutor='.$target)->assertJsonPath('props.target.id', $target)
            ->assertJsonPath('props.defaults.language', 'teachEnglish')->assertJsonPath('props.defaults.grade', 'gradeNine');
        $terms = $this->requestData(['grade' => 'gradeNine', 'language' => 'teachEnglish', 'target' => $target, 'private_support' => 'Private reminder']);
        $id = $this->postJson('/requests', ['terms' => $terms])->assertOk()->json('id');
        $url = '/requests/'.$id;
        $this->postJson($url.'/transition', ['status' => 'open', 'version' => 1, 'confirmed' => true])->assertOk();
        $this->page('/requests?invite='.$target)->assertJsonPath('props.requests.total', 0);
        $this->get('/find-work/'.$id)->assertNotFound();
        $this->page($url)->assertJsonPath('props.target.id', $target)->assertJsonPath('props.record.private', true);
        $this->member($tutor);
        $this->page('/requests')->assertJsonPath('props.incoming.data.0.id', $id)->assertJsonPath('props.incoming.data.0.invitation', 'pending')
            ->assertDontSee('Private reminder');
        $this->get($url)->assertNotFound();
        $this->postJson('/requests', ['terms' => $terms])->assertForbidden();
        $this->member($owner);
        $ineligible = $this->draftRequest($owner, ['target' => $target, 'grade' => 'gradeTen', 'language' => 'teachEnglish']);
        $this->postJson('/requests/'.$ineligible->public_id.'/transition', ['status' => 'open', 'version' => 1, 'confirmed' => true])->assertConflict();
        self::assertSame('draft', $ineligible->refresh()->status);
        $this->assertDatabaseCount('tutor_invitations', 1);
    }

    public function test_new_guardian_relationship_never_restores_old_authority_or_exposes_private_note(): void
    {
        $owner = $this->participant('Guardian');
        $learner = $this->participant('Student');
        $source = $this->link($owner, $learner);
        $terms = $this->requestData(['kind' => 'linked', 'source' => $source, 'private_support' => 'Private reminder']);
        $original = $this->requestData(['kind' => 'linked', 'source' => $source, 'title' => 'My unfinished draft']);
        $url = '/requests/'.$this->member($owner)->postJson('/requests', ['terms' => $original])->assertOk()->json('id');
        $this->putJson($url, ['terms' => $terms, 'version' => 1, 'confirmed' => true])->assertOk();
        $this->postJson($url.'/transition', ['status' => 'open', 'version' => 2, 'confirmed' => true])->assertOk()->assertJsonPath('manage', false);
        $this->get($url)->assertNotFound();
        $this->member($learner);
        $this->page($url)->assertJsonPath('props.options.0.customer', 'Student')->assertJsonPath('props.options.0.payer', 'Guardian')
            ->assertJsonPath('props.record.data.private_support', null)->assertDontSee('Private reminder')->assertDontSee('My unfinished draft');
        app(ChangeGuardianLink::class)->execute($learner, $source, 'revoke');
        self::assertNotSame($source, $this->link($owner, $learner));
        $this->get($url)->assertNotFound();
        $this->page('/requests')->assertJsonPath('props.requests.total', 0);
        self::assertFalse(app(RequestAuthority::class)->current()->exists());
    }

    public function test_online_is_nationwide_and_only_approved_local_anchors_survive_catalog_changes(): void
    {
        $owner = $this->participant();
        $online = $this->openRequest($owner);
        $local = $this->openRequest($owner, ['format' => 'formatInPerson', 'area' => 'areaUniversity']);
        $authority = app(RequestAuthority::class);
        self::assertSame(2, $authority->current()->count());
        DB::table('reference_values')->where('code', 'areaBahirDar')->update(['active' => false]);
        self::assertSame([$online->id], $authority->current()->pluck('r.id')->all());
        $this->member($owner)->get('/requests/'.$local->public_id)->assertNotFound();
        self::assertSame(2, TutoringRequest::count());
    }

    public function test_a_name_typed_in_the_brief_cannot_be_published_or_added_to_an_open_request(): void
    {
        $owner = $this->participant('Guardian');
        $learner = $this->participant('Hana Example');
        $terms = ['kind' => 'linked', 'source' => $this->link($owner, $learner)];
        $unsafe = $terms + ['brief' => 'Please help Hana with equations.'];
        $draft = $this->draftRequest($owner, $unsafe);
        $this->member($owner)->postJson('/requests/'.$draft->public_id.'/transition', ['version' => 1, 'status' => 'open', 'confirmed' => true])
            ->assertUnprocessable()->assertJsonPath('errors.brief.0', 'rqPrivacy')->assertDontSee('Hana');
        $this->assertNull($draft->refresh()->published_at);
        $open = $this->openRequest($owner, $terms);
        $this->member($learner)->putJson('/requests/'.$open->public_id, ['terms' => $this->requestData($unsafe), 'version' => 2, 'confirmed' => true])
            ->assertUnprocessable()->assertJsonPath('errors.brief.0', 'rqPrivacy')->assertDontSee('Hana');
        self::assertSame(1, $open->refresh()->revision);
    }
}
