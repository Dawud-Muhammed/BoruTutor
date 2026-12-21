<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Content\ManagePublicContent;
use App\Actions\Media\ReadTutorEvidence;
use App\Actions\Profiles\UpdateMemberProfile;
use App\Enums\ReviewPermission;
use App\Models\MemberProfile;
use App\Models\ProfileSubmission;
use App\Models\PublicContentRevision;
use App\Models\User;
use App\Policies\VerificationPolicy;
use App\Queries\ProfileData;
use App\Queries\TutorEligibility;
use App\Services\Access\Authority;
use Database\Seeders\Demo\DemoDatabaseSeeder;
use Database\Seeders\Demo\DemoScenarios;
use DomainException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/borututor-demo-'.bin2hex(random_bytes(12));
        mkdir($this->directory, 0700);
        config([
            'ai.fake' => true,
            'filesystems.disks.private-media.root' => $this->directory.'/media',
        ]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        (new Filesystem)->deleteDirectory($this->directory);
    }

    private function account(string $key): User
    {
        return User::where('email', "bt-demo-{$key}@example.invalid")->firstOrFail();
    }

    private function load(string ...$keys): void
    {
        app(DemoDatabaseSeeder::class)->run($keys, 'apply');
    }

    private function reviewStatus(string $key): array
    {
        return ProfileSubmission::whereHas('record', fn ($record) => $record->where('subject_id', $this->account($key)->id))
            ->orderBy('id')->pluck('status')->all();
    }

    private function snapshot(string ...$tables): array
    {
        return array_map(static fn ($table) => hash('sha256', DB::table($table)->orderBy('id')->get()->toJson()), $tables);
    }

    public function test_seed_01_02_03_essential_installation_respects_edits_and_does_not_grant_new_abilities(): void
    {
        $this->seed();
        $this->seed();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('roles', 0);
        $this->assertDatabaseCount('permissions', 7);
        $this->assertDatabaseCount('public_content_revisions', 6);
        $this->assertSame(6, DB::table('permissions')->where('available', true)->count());
        $this->assertSame(7, count(ReviewPermission::cases()));
        $this->assertDatabaseHas('permissions', ['code' => 'disputes.review', 'available' => false]);

        $this->load('basic-reviewer');
        $owner = $this->account('owner');
        $owner->forceFill(['locale' => 'am'])->save();
        $content = app(ManagePublicContent::class);
        $en = PublicContentRevision::where('locale', 'en')->firstOrFail();
        $fields = ['headline' => 'Private first revision.'] + $en->fields;
        $draft = $content->draft($owner, 'en', $en->version, $fields, $en->popular);
        $released = $content->publish($owner, 'en', $draft->version, 'other');
        $content->draft($owner, 'en', $released->version, ['headline' => 'Second draft.'] + $fields, $en->popular);
        $tables = ['users', 'staff_grants', 'roles', 'public_content_revisions', 'access_events'];
        $before = $this->snapshot(...$tables);
        $this->seed();
        $this->seed();
        $this->assertSame($before, $this->snapshot(...$tables));
        $this->assertDatabaseCount('role_permissions', 2);
        $this->assertDatabaseMissing('role_permissions', ['permission_code' => 'tutor_credentials.review']);
    }

    public function test_seed_04_05_07_11_full_run_has_no_external_delivery_and_preserves_unrelated_members_and_reruns(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        $original = User::factory()->create();
        $untouched = $original->fresh()->getRawOriginal();
        $this->artisan('borututor:demo-seed --list')->expectsOutputToContain('tutor-resubmitted')->assertSuccessful();
        $this->artisan('borututor:demo-seed --dry-run')->expectsOutputToContain('Would add')->assertSuccessful();
        $this->assertDatabaseCount('users', 1);
        $this->assertFileDoesNotExist($this->directory.'/accounts.json');
        $this->load();
        $this->assertDatabaseCount('users', 1 + count(DemoScenarios::NAMES));
        $this->assertTrue($untouched === $original->fresh()->getRawOriginal());
        $this->assertTrue($this->account('owner')->privilegedReady());
        $this->assertTrue($this->account('member')->hasVerifiedMobile());
        $this->assertNull(MemberProfile::find($this->account('no-profile')->id));
        $this->assertNull(MemberProfile::findOrFail($this->account('basic-draft')->id)->introduction);
        $this->assertSame(['approved'], $this->reviewStatus('basic-approved'));
        $this->assertSame(['pending'], $this->reviewStatus('basic-pending'));
        $this->assertSame(['rejected'], $this->reviewStatus('basic-rejected'));
        $path = $this->directory.'/accounts.json';
        $this->assertSame(0600, fileperms($path) & 0777);
        $credentials = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(count(DemoScenarios::NAMES), array_unique(array_column($credentials, 'password')));
        $this->assertTrue(Hash::check($credentials['owner']['password'], $this->account('owner')->password));
        $this->assertTrue(hash_equals(decrypt($this->account('owner')->two_factor_secret), $credentials['owner']['secret']));
        $this->assertDatabaseCount('guardian_links', 6);
        $this->assertDatabaseCount('family_rosters', 2);
        $this->assertDatabaseCount('group_memberships', 4);
        $this->assertDatabaseCount('group_invitations', 6);
        $this->assertDatabaseCount('observation_requests', 3);
        $this->assertDatabaseCount('observation_decisions', 7);
        $this->assertDatabaseCount('participation_revisions', 6);
        $this->assertDatabaseCount('participant_concerns', 1);
        $tables = ['guardian_links', 'family_rosters', 'family_roster_members', 'study_groups', 'group_invitations',
            'group_memberships', 'participation_revisions', 'participation_members', 'participant_concerns', 'observation_requests', 'observation_decisions',
            'users', 'roles', 'staff_grants', 'access_events', 'profile_submissions', 'profile_decisions', 'media', 'jobs', 'tutor_qualifications', 'public_content_revisions'];
        $before = $this->snapshot(...$tables);
        $this->assertSame(0, Artisan::call('borututor:demo-seed --apply'));
        $this->assertStringNotContainsString($credentials['owner']['password'], Artisan::output());
        $this->assertStringNotContainsString($credentials['owner']['secret'], Artisan::output());
        $this->assertSame($before, $this->snapshot(...$tables));
        $this->assertDatabaseCount('ai_usage', 0);
        $this->assertDatabaseCount('sms_outbox_messages', 0);
        $this->assertDatabaseCount('tutoring_commission_policies', 0);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_seed_06_guard_rejects_misconfiguration_even_when_invoked_directly(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('borututor:demo-seed --apply')->assertFailed();
        $this->app['env'] = 'testing';
        foreach ([
            'database.connections.pgsql.database' => 'borututor', 'database.connections.pgsql.username' => 'borututor',
            'database.connections.pgsql.url' => 'pgsql://invalid', 'mail.default' => 'smtp', 'ai.fake' => false,
            'ai.key' => 'unused', 'filesystems.disks.private-media.root' => base_path('public/media'),
        ] as $option => $bad) {
            $original = config($option);
            config([$option => $bad]);
            try {
                $this->load();
                $this->fail('Unsafe configuration accepted.');
            } catch (DomainException) {
                $this->assertDatabaseCount('users', 0);
            } finally {
                config([$option => $original]);
            }
        }
        $this->assertFileDoesNotExist($this->directory.'/accounts.json');
    }

    public function test_seed_08_tutor_details_review_replacement_and_revocation_follow_domain_rules(): void
    {
        $this->load();
        $eligibility = app(TutorEligibility::class);
        $profiles = app(ProfileData::class);
        foreach (['online' => 1, 'in-person' => 1, 'hybrid' => 2, 'tutor-private' => 1] as $key => $formats) {
            $member = $this->account($key);
            $profile = MemberProfile::findOrFail($member->id);
            $this->assertTrue($eligibility->professional($member));
            $this->assertSame($key !== 'tutor-private', $profile->published);
            $data = $profiles->editor($member, $profile);
            $this->assertSame([], $profiles->missing($data, 'tutor'));
            $this->assertCount($formats, $data['availability']);
            $this->assertNotEmpty($data['accommodation']);
            $this->assertGreaterThan(0, $profile->rate_santim);
            if ($key === 'hybrid') {
                $this->assertCount(3, $data['pairs']);
                $this->assertEqualsCanonicalizing(['areaNationwide', 'areaBahirDar'], $data['area']);
            }
        }
        $this->assertSame(['pending'], $this->reviewStatus('tutor-pending'));
        $this->assertSame(['rejected'], $this->reviewStatus('tutor-rejected'));
        $this->assertSame(['rejected', 'pending'], $this->reviewStatus('tutor-resubmitted'));
        $this->assertSame(['revoked'], $this->reviewStatus('tutor-revoked'));
        $this->assertFalse(MemberProfile::findOrFail($this->account('tutor-revoked')->id)->published);
        $this->assertDatabaseHas('media', ['owner_id' => $this->account('tutor-resubmitted')->id, 'status' => 'retired']);
        foreach (['aspiring', 'tutor-draft', 'tutor-pending', 'tutor-rejected', 'tutor-resubmitted', 'tutor-revoked'] as $key) {
            $this->assertFalse($eligibility->professional($this->account($key)));
        }
    }

    public function test_seed_09_10_scopes_and_private_evidence_are_distinct(): void
    {
        $this->load('basic-pending', 'tutor-pending', 'staff', 'other-reviewer', 'revoked-staff', 'member');
        $this->assertDatabaseCount('users', 9);
        $policy = app(VerificationPolicy::class);
        $profiles = $this->account('basic-reviewer');
        $credentials = $this->account('tutor-reviewer');
        $basic = ProfileSubmission::where('kind', 'basic')->firstOrFail();
        $tutor = ProfileSubmission::where('kind', 'tutor')->firstOrFail();
        $this->assertTrue($policy->decide($profiles, $basic));
        $this->assertFalse($policy->decide($profiles, $tutor));
        $this->assertTrue($policy->decide($credentials, $tutor));
        $this->assertFalse($policy->decide($credentials, $basic));
        $this->assertTrue(app(Authority::class)->canReview($this->account('other-reviewer')));
        $this->assertFalse(app(Authority::class)->canReview($this->account('revoked-staff')));
        $uuid = $tutor->snapshot['qualifications'][0]['evidence_uuid'];
        $read = app(ReadTutorEvidence::class);
        $this->assertStringStartsWith("\xff\xd8", $read->execute($credentials, $uuid, $tutor->id));
        foreach (['owner', 'member', 'staff', 'basic-reviewer', 'other-reviewer', 'revoked-staff'] as $key) {
            try {
                $read->execute($this->account($key), $uuid, $tutor->id);
                $this->fail('Unassigned reader opened a sample.');
            } catch (HttpException $failure) {
                $this->assertSame(404, $failure->getStatusCode());
            }
        }
    }

    public function test_approved_tutors_and_credential_reviewers_have_no_editorial_authority(): void
    {
        $this->load('online', 'tutor-pending', 'staff');
        $reviewer = $this->account('tutor-reviewer');
        $tutor = $this->account('online');
        $this->assertTrue(app(TutorEligibility::class)->professional($tutor));
        $this->assertTrue(app(VerificationPolicy::class)->decide($reviewer, ProfileSubmission::where('kind', 'tutor')->where('status', 'pending')->firstOrFail()));
        $this->postJson('/owner/content/release')->assertUnauthorized();
        $this->postJson('/owner/branding/draft')->assertUnauthorized();
        foreach ([$tutor, $reviewer, $this->account('staff')] as $actor) {
            $this->actingAs($actor)->withSession(['member_version' => $actor->session_version, 'auth.password_confirmed_at' => now()->timestamp]);
            $this->getJson('/owner/content')->assertForbidden();
            $this->postJson('/owner/content/release')->assertForbidden();
            $this->postJson('/owner/content/translations')->assertForbidden();
            $this->postJson('/owner/branding/draft')->assertForbidden();
        }
        $reviewer->forceFill(['suspended_at' => now()])->save();
        $this->actingAs($reviewer)->withSession(['member_version' => $reviewer->session_version])->postJson('/owner/content/release')->assertForbidden();
        $this->assertGuest();
        $owner = $this->account('owner');
        $this->actingAs($owner)->withSession(['member_version' => $owner->session_version + 1, 'auth.password_confirmed_at' => now()->timestamp])->postJson('/owner/branding/draft')->assertForbidden();
        $this->assertGuest();
        $this->assertDatabaseCount('content_releases', 0);
        $this->assertDatabaseCount('branding_revisions', 0);
        $this->assertDatabaseCount('ai_usage', 0);
    }

    public function test_seed_12_removal_requires_specific_unmodified_accounts_with_matching_credentials_and_no_links(): void
    {
        $original = User::factory()->create();
        $this->artisan('borututor:demo-seed --apply --scenario=member --scenario=no-profile')->assertSuccessful();
        $this->assertDatabaseCount('users', 3);
        $this->artisan('borututor:demo-seed --remove')->assertFailed();
        $this->artisan('borututor:demo-seed --remove --scenario=member')->assertSuccessful();
        $this->assertDatabaseCount('users', 2);
        $this->assertModelExists($original);
        $member = $this->account('no-profile');
        app(UpdateMemberProfile::class)->execute($member, 0, 'Demo', 'Keep this edited record.');
        $this->artisan('borututor:demo-seed --remove --scenario=no-profile')->assertFailed();
        $this->assertModelExists($member);
        $this->assertDatabaseCount('member_profiles', 1);
        unlink($this->directory.'/accounts.json');
        $this->artisan('borututor:demo-seed --apply --scenario=no-profile')->assertFailed();
        $this->artisan('borututor:demo-seed --remove --scenario=no-profile')->assertFailed();
        $this->assertModelExists($member);
    }

    public function test_an_unrelated_owner_cannot_be_adopted_or_replaced(): void
    {
        $owner = User::factory()->withTwoFactor()->create(['category' => 'owner']);
        $this->artisan('borututor:demo-seed --apply')->assertFailed();
        $this->assertDatabaseCount('users', 1);
        $this->assertModelExists($owner);
        $this->assertDatabaseCount('roles', 0);
        $this->assertFileDoesNotExist($this->directory.'/accounts.json');
    }
}
