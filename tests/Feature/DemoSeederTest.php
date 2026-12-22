<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Bookmarks\SetRequestBookmark;
use App\Actions\Content\ManagePublicContent;
use App\Actions\Discovery\SearchTutors;
use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Groups\ChangeGroupMembership;
use App\Actions\Media\ReadTutorEvidence;
use App\Actions\Media\ReadTutorPortrait;
use App\Actions\Notifications\UpdateNotificationPreferences;
use App\Actions\Profiles\UpdateMemberProfile;
use App\Data\ServiceAreas;
use App\Enums\ReviewPermission;
use App\Models\MemberProfile;
use App\Models\ProfileSubmission;
use App\Models\PublicContentRevision;
use App\Models\User;
use App\Policies\VerificationPolicy;
use App\Queries\ProfileData;
use App\Queries\Scheduling\Availability;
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
        return array_map(static fn ($table) => hash('sha256', DB::table($table)->get()->map(static fn ($row) => json_encode($row, JSON_THROW_ON_ERROR))->sort()->values()->toJson()), $tables);
    }

    public function test_seed_01_02_03_essential_installation_respects_edits_and_does_not_grant_new_abilities(): void
    {
        $this->seed();
        $this->seed();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('tutor_service_areas', 0);
        $this->assertDatabaseCount('tutor_bookmarks', 0);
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
        $this->assertDatabaseCount('tutor_service_areas', 21);
        $this->assertDatabaseCount('tutor_bookmarks', 0);
        $this->assertSame(24, DB::table('media')->where('purpose', 'profile_photo')->where('status', 'active')->count());
        $this->assertSame(27, app(TutorEligibility::class)->discoverable()->count());
        $this->assertSame(24, DB::table('tutoring_requests')->where('status', 'open')->whereNull('target_id')->count());
        $this->assertDatabaseCount('tutor_hires', 1);
        $this->assertDatabaseHas('request_revisions', ['title' => 'Grade 10 Mathematics', 'sessions' => 1, 'frequency' => 1]);
        $this->assertDatabaseHas('request_revisions', ['title' => 'Grade 11 Biology', 'availability->flexible' => true]);
        self::assertSame('16:00', DB::table('request_revisions')->where('title', 'Grade 9 English')->value('availability->times->1->start'));
        self::assertTrue($this->account('local-12')->display_preferences['reducedMotion']);
        $this->assertDatabaseCount('tutor_proposals', 9);
        $this->assertDatabaseCount('proposal_offers', 11);
        $this->assertDatabaseCount('tutor_invitations', 6);
        $locations = DB::table('tutor_service_areas')->orderBy('user_id')->get()->toJson();
        $tables = ['tutoring_requests', 'request_revisions', 'request_requirements', 'request_bookmarks', 'tutor_proposals', 'proposal_offers', 'tutor_hires', 'tutor_invitations', 'notifications', 'guardian_links', 'family_rosters', 'family_roster_members', 'study_groups', 'group_invitations',
            'group_memberships', 'participation_revisions', 'participation_members', 'participant_concerns', 'observation_requests', 'observation_decisions',
            'users', 'roles', 'staff_grants', 'access_events', 'profile_submissions', 'profile_decisions', 'media', 'jobs', 'tutor_qualifications', 'public_content_revisions'];
        $before = $this->snapshot(...$tables);
        $this->assertSame(0, Artisan::call('borututor:demo-seed --apply'));
        $output = Artisan::output();
        $this->assertStringContainsString('Kept existing tutoring requests', $output);
        $this->assertStringNotContainsString($credentials['owner']['password'], $output);
        $this->assertStringNotContainsString($credentials['owner']['secret'], $output);
        $this->assertSame($before, $this->snapshot(...$tables));
        $this->assertSame($locations, DB::table('tutor_service_areas')->orderBy('user_id')->get()->toJson());
        $this->assertDatabaseCount('tutor_bookmarks', 0);
        $this->assertDatabaseCount('ai_usage', 0);
        $this->assertDatabaseCount('sms_outbox_messages', 0);
        $this->assertDatabaseCount('tutoring_commission_policies', 0);
        $member = $this->account('member');
        $listing = DB::table('tutoring_requests')->where('status', 'open')->whereNull('target_id')->firstOrFail();
        app(SetRequestBookmark::class)->execute($member, $listing->public_id, true);
        $this->artisan('borututor:demo-seed --remove --scenario=member')->assertFailed();
        $this->assertDatabaseHas('request_bookmarks', ['user_id' => $member->id, 'request_id' => $listing->id]);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_agreement_examples_preserve_accepted_revisions_and_commercial_history_on_repeat(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        $demo = app(DemoDatabaseSeeder::class);
        $demo->run([], 'dry-run', true);
        $this->assertDatabaseCount('users', 0);
        $demo->run([], 'apply', true);
        $counts = ['users' => 58, 'tutor_hires' => 22, 'agreement_drafts' => 1, 'agreement_revisions' => 17,
            'agreement_acceptances' => 12, 'agreement_finalizations' => 4, 'tutoring_commission_policies' => 1,
            'agreement_conditions' => 1, 'tutor_payout_destinations' => 1];
        foreach ($counts as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
        $this->assertDatabaseHas('request_revisions', ['title' => 'Monthly mathematics', 'unit' => 'month', 'sessions' => 8, 'duration' => 120]);
        $selam = $this->account('hybrid');
        $lessons = array_map(static fn ($day) => ['date' => '2027-02-'.$day, 'time' => '16:00', 'minutes' => 120], ['01', '03', '08', '10', '15', '17', '22', '24']);
        self::assertTrue(Availability::openPlan($selam->id, 'formatOnline', $lessons));
        self::assertFalse(Availability::openPlan($selam->id, 'formatOnline', [['date' => '2027-02-03', 'time' => '18:00', 'minutes' => 60]]));
        $tables = [...array_keys($counts), 'agreement_consents', 'agreement_withdrawals', 'access_events', 'notifications', 'jobs', 'staff_grants', 'request_revisions', 'member_profiles', 'tutor_availability', 'profile_decisions'];
        $before = $this->snapshot(...$tables);
        $demo->run([], 'apply', true);
        self::assertSame($before, $this->snapshot(...$tables));
        self::assertTrue(Availability::openPlan($selam->id, 'formatOnline', $lessons));
        $free = DB::table('agreement_revisions')->where('total', 0)->sole();
        self::assertNull($free->destination);
        self::assertSame([], json_decode($free->quote, true, flags: JSON_THROW_ON_ERROR)['units']);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_bookings_add_upcoming_lessons_once_and_retain_every_demo_decision(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        $demo = app(DemoDatabaseSeeder::class);
        $demo->run([], 'dry-run', bookings: true);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('bookings', 0);
        $demo->run([], 'apply', bookings: true);
        $counts = ['users' => 58, 'tutor_hires' => 52, 'agreement_revisions' => 48, 'agreement_finalizations' => 35,
            'bookings' => 20, 'booking_sessions' => 21, 'reservation_attempts' => 21, 'participant_claims' => 51,
            'schedule_changes' => 3, 'booking_cancellations' => 2, 'collection_simulations' => 3];
        foreach ($counts as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
        self::assertSame(41, DB::table('participant_claims')->whereNull('released_at')->count());
        $this->assertDatabaseHas('collection_simulations', ['credit' => 'fictional-late-credit', 'outcome' => 'review']);
        $this->assertDatabaseHas('booking_cancellations', ['review' => true, 'previous_status' => 'confirmed']);
        $this->assertDatabaseHas('bookings', ['status' => 'voluntary']);
        $this->assertDatabaseHas('bookings', ['status' => 'expired']);
        $tables = [...array_keys($counts), 'agreement_acceptances', 'access_events', 'notifications', 'jobs', 'roles', 'staff_grants',
            'tutor_availability', 'tutor_payout_destinations', 'group_memberships', 'guardian_links'];
        $before = $this->snapshot(...$tables);
        $this->travel(8)->days();
        $this->artisan('borututor:demo-seed --apply --bookings')->expectsOutputToContain('Kept fictional schedules')->assertSuccessful();
        self::assertSame($before, $this->snapshot(...$tables));
        $this->assertDatabaseCount('sms_outbox_messages', 0);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_messaging_uses_guarded_booking_examples_once_and_keeps_decisions_and_attachment_bindings(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        $this->artisan('borututor:demo-seed --dry-run --messaging')->expectsOutputToContain('Would add private conversations')->assertSuccessful();
        $this->assertDatabaseCount('users', 0);
        $this->artisan('borututor:demo-seed --apply --bookings')->assertSuccessful();
        $decisions = $this->snapshot('booking_cancellations', 'schedule_changes', 'agreement_responses', 'profile_decisions');
        $this->artisan('borututor:demo-seed --apply --messaging')->assertSuccessful();
        self::assertSame($decisions, $this->snapshot('booking_cancellations', 'schedule_changes', 'agreement_responses', 'profile_decisions'));
        $counts = ['users' => 58, 'bookings' => 24, 'collection_simulations' => 7,
            'conversations' => 9, 'messages' => 17, 'message_attachments' => 2];
        foreach ($counts as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
        self::assertSame(2, DB::table('message_attachments')->whereNotNull('message_id')->count());
        self::assertSame(1, $this->account('ruth')->notifications()->where('type', 'message.new')->whereNotNull('read_at')->count());
        self::assertSame(1, $this->account('hana')->unreadNotifications()->where('type', 'message.new')->count());
        $tables = [...array_keys($counts), 'conversation_participants', 'notification_preferences', 'media', 'notifications', 'jobs', 'agreement_revisions',
            'agreement_finalizations', 'group_memberships', 'reservation_attempts', 'participant_claims', 'access_events'];
        $before = $this->snapshot(...$tables);
        $this->travel(8)->days();
        $this->artisan('borututor:demo-seed --apply --messaging')->expectsOutputToContain('Kept fictional conversations')->assertSuccessful();
        self::assertSame($before, $this->snapshot(...$tables));
        $this->assertDatabaseCount('sms_outbox_messages', 0);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_discovery_examples_cover_geo_controls_portrait_consent_and_retained_changes(): void
    {
        $keys = ['local-01', 'local-02', 'local-09', 'local-10', 'local-11', 'local-pending', 'local-suspended',
            'local-private', 'local-revoked', 'member', 'in-person', 'online'];
        $this->load(...$keys);
        $eligible = app(TutorEligibility::class)->discoverable();
        $this->assertSame(7, $eligible->count());
        foreach (['local-pending', 'local-suspended', 'local-private', 'local-revoked'] as $key) {
            $this->assertFalse((clone $eligible)->whereKey($this->account($key)->id)->exists());
        }
        $this->assertDatabaseMissing('tutor_service_areas', ['user_id' => $this->account('in-person')->id]);
        [$lat, $lng] = ServiceAreas::POINTS['areaBahirDar'];
        $rows = DB::select(<<<'SQL'
            SELECT user_id, ST_Distance(origin, centre) AS metres, coverage_m
            FROM tutor_service_areas, (SELECT ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography AS centre) point
            SQL, [$lng, $lat]);
        $locations = collect($rows)->keyBy('user_id');
        $first = $this->account('local-01');
        $second = $this->account('local-02');
        $boundary = $this->account('local-09');
        $this->assertEquals(600, $locations[$first->id]->metres);
        $this->assertEquals(600, $locations[$second->id]->metres);
        $this->assertEquals(5000, $locations[$boundary->id]->metres);
        $this->assertEquals(5001, $locations[$this->account('local-10')->id]->metres);
        $unserved = $locations[$this->account('local-11')->id];
        $this->assertLessThan(5000, $unserved->metres);
        $this->assertGreaterThan($unserved->coverage_m, $unserved->metres);
        $this->assertLessThan(600, $locations[$this->account('local-pending')->id]->metres);
        $nearby = app(SearchTutors::class)->execute(['area' => 'areaBahirDar', 'radius' => 5, 'sort' => 'nearest']);
        $this->assertSame(3, $nearby['total']);
        $this->assertSame([$first->name, $second->name, $boundary->name], array_column($nearby['tutors'], 'display_name'));

        $profile = MemberProfile::findOrFail($first->id);
        $jpeg = app(ReadTutorPortrait::class)->execute(null, $profile->public_id, $profile->portrait_revision);
        $this->assertSame([256, 256], array_slice(getimagesizefromstring($jpeg), 0, 2));
        $bookmark = ['user_id' => $this->account('member')->id, 'tutor_id' => $first->id];
        DB::table('tutor_bookmarks')->insert($bookmark);
        $this->artisan('borututor:demo-seed --remove --scenario=member')->assertFailed();
        DB::table('tutor_service_areas')->where('user_id', $first->id)->update(['coverage_m' => 1000]);
        $this->load(...$keys);
        $this->assertDatabaseCount('tutor_bookmarks', 1);
        $this->assertDatabaseHas('tutor_bookmarks', $bookmark);
        $this->assertDatabaseHas('tutor_service_areas', ['user_id' => $first->id, 'coverage_m' => 1000]);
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

    public function test_demo_removal_preserves_notification_preferences(): void
    {
        $this->load('member');
        $user = $this->account('member');
        app(UpdateNotificationPreferences::class)->execute($user, 'messages', false);
        $this->artisan('borututor:demo-seed --remove --scenario=member')->assertFailed();
        $this->assertModelExists($user);
        $this->assertDatabaseHas('notification_preferences', ['user_id' => $user->id, 'category' => 'messages', 'enabled' => false]);
    }

    public function test_catalogue_upgrade_skips_changed_participants_without_restoring_revoked_authority(): void
    {
        $this->load('guardian');
        $this->artisan('borututor:demo-seed --dry-run')->expectsOutputToContain('Would add tutoring requests')->assertSuccessful();
        $this->assertDatabaseCount('tutoring_requests', 0);
        $learner = $this->account('liya');
        $source = DB::table('guardian_links')->where('learner_id', $learner->id)->where('status', 'accepted')->firstOrFail();
        app(ChangeGuardianLink::class)->execute($learner, $source->id, 'revoke');
        $this->artisan('borututor:demo-seed --dry-run')->expectsOutputToContain('Skipped tutoring requests')->assertSuccessful();
        $this->artisan('borututor:demo-seed --apply')->expectsOutputToContain('Skipped tutoring requests')->assertSuccessful();
        $this->assertDatabaseHas('guardian_links', ['id' => $source->id, 'status' => 'revoked']);
        $this->assertDatabaseCount('tutoring_requests', 0);
        $this->assertDatabaseCount('tutor_invitations', 0);
    }

    public function test_catalogue_requires_the_original_group_version(): void
    {
        $this->load('sami');
        $group = DB::table('study_groups')->where('leader_id', $this->account('sami')->id)->firstOrFail();
        app(ChangeGroupMembership::class)->execute($this->account('abel'), $group->id, 'leave', $group->version);
        $this->artisan('borututor:demo-seed --dry-run')->expectsOutputToContain('Skipped tutoring requests')->assertSuccessful();
        $this->assertDatabaseCount('tutoring_requests', 0);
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
