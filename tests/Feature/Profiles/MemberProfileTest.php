<?php

declare(strict_types=1);

namespace Tests\Feature\Profiles;

use App\Actions\Profiles\PublishProfile;
use App\Actions\Profiles\UpdateTutorDetails;
use App\Enums\AccountCategory;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\ProfileSubmission;
use App\Models\User;
use App\Queries\TutorEligibility;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ProfileFixtures;
use Tests\TestCase;

final class MemberProfileTest extends TestCase
{
    use ProfileFixtures,RefreshDatabase;

    private User $member;

    private TutorEligibility $eligibility;

    protected function setUp(): void
    {
        parent::setUp();
        $disk = Storage::fake('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('evidence'));
        $this->seed(ReferenceSeeder::class);
        $this->member = User::factory()->create();
        $this->eligibility = app(TutorEligibility::class);
    }

    private function enter(User $actor): void
    {
        $this->actingAs($actor)->withHeader('X-Profile-Scope', (string) $actor->id)
            ->withSession(['auth.password_confirmed_at' => time(), 'member_version' => $actor->session_version]);
    }

    private function professional(bool $verified, bool $published = false): void
    {
        $this->assertSame($verified, $this->eligibility->professional($this->member));
        foreach (['application', 'proposal', 'hire'] as $use) {
            $this->assertSame($verified, $this->eligibility->permits($this->member, $use));
        }
        foreach (['discovery', 'invitation'] as $use) {
            $this->assertSame($published, $this->eligibility->permits($this->member, $use));
        }
        $this->assertFalse($this->eligibility->permits($this->member, 'unknown'));
        $this->assertSame(AccountCategory::Member, $this->member->refresh()->category);
    }

    public function test_t04_one_member_one_draft_two_formats_exact_rates_and_no_privilege_escalation(): void
    {
        $this->get('/profile')->assertRedirect();
        $member = $this->member;
        $this->enter($member);
        $this->get('/profile')->assertOk();
        $this->assertDatabaseCount('member_profiles', 0);
        $basic = ['version' => 0, 'display_name' => 'Hana', 'introduction' => 'A private introduction.'];
        $this->withHeader('X-Profile-Scope', '-1')->postJson('/profile', $basic)->assertForbidden();
        $this->enter($member);
        $this->postJson('/profile', $basic + ['approved' => true])->assertUnprocessable();
        $this->postJson('/profile', $basic)->assertRedirect();
        $this->postJson('/profile', $basic)->assertJsonValidationErrors('version');
        $draft = $this->tutorDraft(1);
        $draft['rate'] = '9999999999999.99';
        $this->postJson('/profile/tutor', $draft)->assertRedirect();
        $this->assertDatabaseCount('member_profiles', 1);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('member_profiles', ['user_id' => $member->id, 'rate_santim' => 999999999999999]);
        $editor = $this->get('/profile/tutor')->assertOk()->inertiaProps('profile');
        $this->assertSame($draft['rate'], $editor['rate']);
        $this->assertSame($draft['availability'], $editor['availability']);
        $this->assertEqualsCanonicalizing($draft['pairs'], $editor['pairs']);
        $this->assertEqualsCanonicalizing(['areaNationwide', 'areaBahirDar'], $editor['area']);
        $this->assertSame(['supportCaptions'], $editor['accommodation']);
        $this->postJson('/profile/tutor/submit', ['version' => 2])->assertJsonValidationErrors('form');
        $this->professional(false);
        $this->expectException(QueryException::class);
        DB::table('member_profiles')->insert(['user_id' => $member->id]);
    }

    public function test_validation_rejects_unsafe_contacts_unsupported_values_and_invalid_windows_without_partial_writes(): void
    {
        $this->enter($this->member);
        foreach ([
            'rate' => ['-1', '0.00', '1.000', 12.34, '3e4', '10000000000000'],
            'unit' => ['minute'], 'timezone' => ['Invalid/Zone'],
            'biography' => ['My phone number is +251 900 000 000', 'Coordinates 11.589, 37.391', '<b>Untrusted markup</b>', 'Write to me at hana@example.test'],
            'experience.0.ends_on' => ['2022-01-01'], 'qualifications.0.completed_on' => ['2038-01-01', '2024-02-30'],
            'pairs.1.subject' => ['notFound'], 'method' => [['supportCaptions']],
            'availability.1.start' => ['09:59', '11:00', '12:01', '25:00'], 'availability.0.day' => [8],
            'format' => [['formatOnline']], 'area' => [['preciseAddress']],
        ] as $key => $values) {
            foreach ($values as $value) {
                $draft = $this->tutorDraft();
                data_set($draft, $key, $value);
                $this->postJson('/profile/tutor', $draft)->assertUnprocessable();
            }
        }
        $draft = $this->tutorDraft();
        $draft['pairs'][] = $draft['pairs'][0];
        $this->postJson('/profile/tutor', $draft)->assertJsonValidationErrors('pairs');
        DB::table('reference_values')->where('code', 'subjectMath')->update(['active' => false]);
        $this->postJson('/profile/tutor', $this->tutorDraft())->assertJsonValidationErrors('pairs');
        $this->assertDatabaseCount('member_profiles', 0);
        $this->assertDatabaseCount('tutor_qualifications', 0);
    }

    public function test_basic_review_needs_no_certificate_and_operates_independently_of_professional_review(): void
    {
        $this->enter($this->member);
        $this->postJson('/profile', ['version' => 0, 'display_name' => 'Hana', 'introduction' => 'I enjoy learning.'])->assertRedirect();
        $this->postJson('/profile/basic/submit', ['version' => 1])->assertRedirect();
        $this->postJson('/profile/basic/submit', ['version' => 2])->assertJsonValidationErrors('version');
        $id = ProfileSubmission::sole()->id;
        $this->assertFalse($this->eligibility->group($this->member));
        $this->assertDatabaseCount('media', 0);
        $staff = $this->staffReviewer('basic');
        $this->decideProfile($staff, $id, 'approved');
        $this->assertTrue($this->eligibility->group($this->member));
        $this->professional(false);
        app(UpdateTutorDetails::class)->execute($this->member, $this->tutorDraft(3));
        $this->attachEvidence($this->member);
        $tutor = $this->submitProfile($this->member, 'tutor');
        $this->decideProfile($this->staffReviewer('tutor'), $tutor, 'approved');
        $this->assertTrue($this->eligibility->group($this->member));
        $this->professional(true);
        $this->decideProfile($staff, $id, 'revoked');
        $this->assertFalse($this->eligibility->group($this->member));
        $this->professional(true);
        $this->get('/dashboard')->assertOk();
    }

    public function test_t07_queue_is_scoped_before_counts_and_search_and_rejection_is_recoverable(): void
    {
        $this->tutor($this->member);
        $this->attachEvidence($this->member);
        $basic = $this->submitProfile($this->member, 'basic');
        $id = $this->submitProfile($this->member, 'tutor');
        $item = ProfileSubmission::findOrFail($id);
        $url = '/staff/verifications/'.$id;
        $feedback = 'Please correct your field of study.';
        $notes = 'Sensitive internal review note.';
        $payload = ['decision' => 'rejected', 'revision' => $item->revision, 'feedback' => $feedback, 'notes' => $notes];
        $this->professional(false);
        $this->enter($this->member);
        $this->postJson($url, $payload)->assertForbidden();
        $this->enter($this->staffReviewer('basic'));
        $this->get($url)->assertNotFound();
        $this->postJson($url, $payload)->assertForbidden();
        $this->enter(User::where('category', 'owner')->sole());
        $this->get($url)->assertForbidden();
        $staff = $this->staffReviewer('tutor');
        $this->enter($staff);
        $this->get('/staff/verifications/'.$basic)->assertNotFound();
        $list = $this->get('/staff/verifications?q=ana&status=pending')->assertOk();
        $this->assertSame(1, $list->inertiaProps('pending'));
        $this->assertSame(1, $list->inertiaProps('records.total'));
        $this->assertSame($id, $list->inertiaProps('records.data.0.id'));
        $this->assertArrayNotHasKey('snapshot', $list->inertiaProps('records.data.0'));
        $this->assertSame(0, $this->get('/staff/verifications?kind=basic')->inertiaProps('records.total'));
        $this->postJson($url, ['feedback' => ''] + $payload)->assertJsonValidationErrors('feedback');
        $this->postJson($url, ['decision' => 'approved'] + $payload)->assertJsonValidationErrors('form');
        $this->postJson($url, $payload)->assertRedirect();
        $this->postJson($url, $payload)->assertJsonValidationErrors('revision');
        $this->get($url)->assertSee($notes);
        $this->assertDatabaseCount('profile_decisions', 1);
        $this->assertNotSame($notes, DB::table('profile_decisions')->value('notes'));
        $this->assertNotSame($feedback, DB::table('profile_decisions')->value('feedback'));
        $this->assertStringNotContainsString($notes, DB::table('access_events')->get()->toJson());
        $this->enter($this->member);
        $this->professional(false);
        $this->get('/dashboard')->assertOk();
        $this->get('/profile/tutor')->assertSee($feedback)->assertDontSee($notes);
        $this->attachEvidence($this->member);
        $new = $this->submitProfile($this->member, 'tutor');
        $this->decideProfile($staff, $new, 'approved');
        $this->professional(true);
        $this->assertFalse($this->eligibility->group($this->member));
        $this->decideProfile($staff, $new, 'revoked');
        $this->professional(false);
        $this->assertDatabaseHas('access_events', ['action' => 'verification.revoked', 'actor_id' => $staff->id]);
    }

    public function test_t07_replacing_pending_or_approved_evidence_requires_a_new_human_inspection(): void
    {
        $profile = $this->tutor($this->member);
        $this->attachEvidence($this->member);
        $first = $this->submitProfile($this->member, 'tutor');
        $staff = $this->staffReviewer('tutor');
        $this->inspectEvidence($staff, $first);
        $this->attachEvidence($this->member);
        $second = $this->submitProfile($this->member, 'tutor');
        $this->enter($staff);
        $payload = ['feedback' => 'Checked this submission.', 'decision' => 'approved', 'revision' => ProfileSubmission::find($first)->revision];
        $this->postJson('/staff/verifications/'.$first, $payload)->assertJsonValidationErrors('revision');
        $this->postJson('/staff/verifications/'.$second, $payload)->assertJsonValidationErrors('revision');
        $payload['revision'] = ProfileSubmission::find($second)->revision;
        $this->postJson('/staff/verifications/'.$second, $payload)->assertJsonValidationErrors('form');
        $this->professional(false);
        $this->assertDatabaseHas('profile_submissions', ['id' => $first, 'status' => 'invalidated']);
        $this->assertDatabaseHas('profile_submissions', ['id' => $second, 'status' => 'pending']);
        $this->inspectEvidence($staff, $second);
        $this->postJson('/staff/verifications/'.$second, $payload)->assertRedirect();
        $this->professional(true);
        app(PublishProfile::class)->execute($this->member, $profile->refresh()->version, true);
        $this->professional(true, true);
        $this->attachEvidence($this->member);
        $this->professional(false);
        $this->assertFalse($profile->refresh()->published);
        $this->assertDatabaseHas('profile_submissions', ['id' => $second, 'status' => 'invalidated']);
    }

    public function test_t08_visitor_and_preview_have_exactly_the_public_fields_and_exclude_private_values(): void
    {
        $member = $this->member;
        $member->forceFill(['accommodations' => ['privateRequirement']])->save();
        $profile = $this->publishedTutor($member);
        $url = '/tutors/'.$profile->public_id;
        $this->enter($member);
        $editor = $this->get('/profile/tutor')->assertOk()->inertiaProps('profile');
        $evidence = $editor['qualifications'][0]['evidence_uuid'];
        $this->assertNotEmpty($evidence);
        $preview = $this->get('/profile/preview')->assertOk();
        $public = $preview->inertiaProps('tutor');
        $fields = ['version', 'publicId', 'display_name', 'headline', 'biography', 'rate', 'unit', 'timezone', 'pairs', 'experience',
            'availability', 'teaching_language', 'method', 'area', 'format', 'accommodation'];
        $this->assertEqualsCanonicalizing([...$fields, 'qualifications', 'verified', 'portrait'], array_keys($public));
        foreach ($fields as $field) {
            $this->assertSame($editor[$field], $public[$field]);
        }
        $this->assertSame($this->tutorDraft()['qualifications'], $public['qualifications']);
        $this->assertTrue($public['verified']);
        $this->assertNull($public['portrait']);
        $this->enter(User::factory()->create());
        $this->get('/profile/preview')->assertNotFound();
        $this->get('/profile/tutor')->assertDontSee($evidence);
        Auth::forgetGuards();
        $this->flushSession();
        $this->get('/profile/preview')->assertRedirect();
        $page = $this->get($url)->assertOk();
        $this->assertSame($public, $page->inertiaProps('tutor'));
        $json = $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])->assertOk();
        $this->assertSame($public, $json->json('props.tutor'));
        $this->assertNull($json->json('props.auth.user'));
        foreach ([$preview, $page, $json] as $response) {
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            foreach ([$evidence, $member->mobile, $member->email, $editor['introduction'], 'privateRequirement', 'Confidential staff note.',
                'Human review complete.', 'evidence_uuid', 'storage_key', '/profile/evidence/'] as $secret) {
                if ($secret) {
                    $this->assertStringNotContainsString($secret, $response->getContent());
                }
            }
        }
        app(PublishProfile::class)->execute($member, $profile->version, false);
        $this->get($url)->assertNotFound();
        $this->professional(true);
    }

    public function test_presentation_requires_republication_but_only_material_edits_require_a_new_approval(): void
    {
        $profile = $this->publishedTutor($this->member);
        $this->professional(true, true);
        $draft = $this->tutorDraft($profile->version);
        $draft['qualifications'][0]['id'] = DB::table('tutor_qualifications')->value('id');
        $draft['rate'] = '275.25';
        $draft['unit'] = 'session';
        $update = app(UpdateTutorDetails::class);
        $update->execute($this->member, $draft);
        $this->professional(true);
        $this->assertFalse($profile->refresh()->published);
        app(PublishProfile::class)->execute($this->member, $profile->version, true);
        $this->professional(true, true);
        $this->member->forceFill(['suspended_at' => now()])->save();
        $this->professional(false);
        $this->member->forceFill(['suspended_at' => null])->save();
        $draft['version'] = $profile->refresh()->version;
        $draft['qualifications'][0]['title'] = 'Physics';
        $update->execute($this->member, $draft);
        $this->professional(false);
    }

    public function test_direct_status_update_cannot_restore_an_old_approval(): void
    {
        $this->publishedTutor($this->member);
        $this->attachEvidence($this->member);
        $this->expectException(QueryException::class);
        DB::table('profile_submissions')->update(['status' => 'approved']);
    }
}
