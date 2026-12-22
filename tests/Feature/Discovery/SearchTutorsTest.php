<?php

declare(strict_types=1);

namespace Tests\Feature\Discovery;

use App\Actions\Discovery\SearchTutors;
use App\Actions\Profiles\PublishProfile;
use App\Data\ServiceAreas;
use App\Models\MemberProfile;
use App\Models\User;
use App\Queries\Scheduling\Availability;
use App\Queries\TutorEligibility;
use App\Support\Localization\Languages;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ProfileFixtures;
use Tests\TestCase;

final class SearchTutorsTest extends TestCase
{
    use ProfileFixtures, RefreshDatabase;

    private SearchTutors $search;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $disk = Storage::fake('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('evidence'));
        $this->search = app(SearchTutors::class);
    }

    public function test_t02_t14a_bahir_dar_checks_both_radii_and_never_returns_exact_coordinates(): void
    {
        $profile = $this->publishedTutor(User::factory()->create());
        $near = ['area' => 'areaBahirDar', 'radius' => 5, 'sort' => 'nearest'];
        self::assertSame(0, $this->search->execute($near)['total']);
        self::assertSame(1, $this->search->execute(['format' => 'formatOnline'])['total']);
        $this->place($profile, 5000, 5000);
        $boundary = $this->search->execute($near);
        self::assertSame(1, $boundary['total']);
        self::assertSame(5, $boundary['tutors'][0]['distance']);
        self::assertSame('areaBahirDar', $boundary['tutors'][0]['place']);
        self::assertStringNotContainsString('11.593', json_encode($boundary, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('37.390', json_encode($boundary, JSON_THROW_ON_ERROR));
        $this->place($profile, 5000.001, 6000);
        self::assertSame(0, $this->search->execute($near)['total']);
        $this->place($profile, 1200, 1000);
        self::assertSame(0, $this->search->execute($near)['total']);
        $this->place($profile, 300, 5000);
        self::assertSame(1, $this->search->execute($near)['tutors'][0]['distance']);
        $device = ['lat' => 11.59364, 'lng' => 37.39077, 'radius' => 3];
        self::assertSame(1, $this->search->execute($device)['total']);
        self::assertSame(0, $this->search->execute(['area' => 'areaAirport', 'radius' => 1])['total']);
        self::assertNull($this->search->execute(['format' => 'formatOnline'] + $device)['tutors'][0]['distance']);
    }

    public function test_one_kilometre_boundary_can_move_when_the_search_origin_is_rounded(): void
    {
        $profile = $this->publishedTutor(User::factory()->create());
        $this->place($profile, 1200, 5000);
        $distance = DB::table('tutor_service_areas')->where('user_id', $profile->user_id)
            ->selectRaw('ST_Distance(origin,ST_SetSRID(ST_Point(37.39,11.59),4326)::geography) AS metres')->first();
        self::assertEqualsWithDelta(816, $distance->metres, 10);
        self::assertSame(0, $this->search->execute(['area' => 'areaBahirDar', 'radius' => 1])['total']);
        $results = $this->search->execute(['lat' => 11.59, 'lng' => 37.39, 'radius' => 1]);
        self::assertSame(1, $results['total']);
        self::assertSame(1, $results['tutors'][0]['distance']);
    }

    private function place(MemberProfile $profile, float $metres, int $coverage): void
    {
        [$lat,$lng] = ServiceAreas::POINTS['areaBahirDar'];
        DB::statement("INSERT INTO tutor_service_areas(user_id,place,origin,coverage_m)
            VALUES (?,'areaBahirDar',ST_Project(ST_SetSRID(ST_MakePoint(?,?),4326)::geography,?::double precision,radians(210)),?)
            ON CONFLICT (user_id) DO UPDATE SET origin=EXCLUDED.origin, coverage_m=EXCLUDED.coverage_m",
            [$profile->user_id, $lng, $lat, $metres, $coverage]);
    }

    public function test_t09_localized_labels_preserve_the_pair_and_all_chosen_requirements(): void
    {
        $profile = $this->publishedTutor(User::factory()->create());
        DB::table('tutor_subjects')->where('subject', 'subjectPhysics')->update(['grade' => 'gradeTwelve']);
        $filters = [
            'grade' => 'gradeNine', 'language' => 'teachEnglish', 'method' => 'methodPractice',
            'format' => 'formatOnline', 'min' => '250.00', 'max' => '250', 'unit' => 'hour',
            'day' => 1, 'start' => '08:00', 'end' => '10:00', 'support' => ['supportCaptions'],
        ];
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $term = Languages::group('support', $locale)['subjectMath'];
            $result = $this->search->execute(['q' => $term] + $filters);
            self::assertSame(1, $result['total']);
            self::assertSame($profile->public_id, $result['tutors'][0]['publicId']);
            self::assertSame('subjectMath', $result['tutors'][0]['pairs'][0]['subject']);
            self::assertSame('250.00', $result['tutors'][0]['rate']);
        }
        foreach ([
            ['q' => 'Mathematics', 'grade' => 'gradeTwelve'], ['subject' => 'subjectMath', 'grade' => 'gradeTwelve'],
            ['q' => 'Biology'], ['language' => 'teachAmharic'], ['method' => 'methodDiscussion'],
            ['format' => 'formatInPerson'], ['max' => '249.99'], ['min' => '250.01'], ['unit' => 'session'],
            ['day' => 2], ['start' => '07:59'], ['end' => '10:01'], ['volunteer' => true],
            ['support' => ['supportCaptions', 'supportStepFree']],
        ] as $changed) {
            self::assertSame(0, $this->search->execute($changed + $filters)['total'], json_encode($changed));
        }
        self::assertSame(1, $this->search->execute(['q' => '  PHYSICS ', 'grade' => 'gradeTwelve'])['total']);
        self::assertSame(1, $this->search->execute(['q' => 'Hana'])['total']);
        self::assertSame(0, $this->search->execute(['q' => '%'])['total']);
        self::assertSame(1, $this->search->execute()['total']);
    }

    public function test_date_search_covers_one_real_window_and_preserves_the_tutors_local_zone(): void
    {
        $profile = $this->publishedTutor(User::factory()->create());
        $date = now(Languages::ZONE)->next('Monday')->toDateString();
        $filters = ['date' => $date, 'start' => '08:00', 'end' => '10:00', 'format' => 'formatOnline'];
        $this->postJson('/tutors/search', $filters)->assertOk()->assertJsonPath('total', 1);
        self::assertSame(0, $this->search->execute(['end' => '10:01'] + $filters)['total']);
        self::assertSame(0, $this->search->execute(['format' => 'formatInPerson'] + $filters)['total']);
        $range = [['date' => $date, 'time' => '08:00', 'minutes' => 120]];
        self::assertTrue(Availability::openPlan($profile->user_id, 'formatOnline', $range));
        self::assertSame([['date' => $date, 'time' => '08:00']], Availability::openings($profile->user_id, 'formatOnline', 120, $date, $date));
        self::assertSame([], Availability::openings($profile->user_id, 'formatOnline', 121, $date, $date));
        $profile->forceFill(['timezone' => 'UTC'])->save();
        self::assertSame(0, $this->search->execute($filters)['total']);
        self::assertSame(1, $this->search->execute(['start' => '11:00', 'end' => '13:00'] + $filters)['total']);
        self::assertFalse(Availability::advertisedPlan($profile->user_id, 'formatOnline', $range));
    }

    public function test_availability_is_half_open_with_a_single_active_format_per_interval(): void
    {
        $this->publishedTutor(User::factory()->create());
        $times = ['day' => 1, 'start' => '10:00'];
        self::assertSame(0, $this->search->execute(['format' => 'formatOnline'] + $times)['total']);
        self::assertSame(1, $this->search->execute(['format' => 'formatInPerson'] + $times)['total']);
        self::assertSame(0, $this->search->execute(['start' => '09:30', 'end' => '10:30'])['total']);
        DB::table('tutor_availability')->where('format', 'formatInPerson')->delete();
        self::assertSame(0, $this->search->execute($times)['total']);
        self::assertSame(['formatOnline'], $this->search->execute()['tutors'][0]['format']);
        DB::table('reference_values')->where('code', 'formatOnline')->update(['active' => false]);
        self::assertSame(0, $this->search->execute()['total']);
    }

    public function test_a_closer_unverified_candidate_and_inactive_records_cannot_affect_the_page(): void
    {
        $eligible = $this->publishedTutor(User::factory()->create());
        $this->place($eligible, 1400, 5000);
        $candidate = User::factory()->create();
        $draft = $this->tutor($candidate);
        $this->place($draft, 100, 5000);
        $this->attachEvidence($candidate);
        $near = ['area' => 'areaBahirDar', 'sort' => 'nearest'];
        $reviewer = $this->staffReviewer('tutor');
        $submission = $this->submitProfile($candidate, 'tutor');
        self::assertSame(1, $this->search->execute($near)['total']);
        $this->decideProfile($reviewer, $submission, 'rejected');
        self::assertSame(1, $this->search->execute($near)['total']);
        $this->decideProfile($this->staffReviewer('basic'), $this->submitProfile($candidate, 'basic'), 'approved');
        self::assertSame(1, $this->search->execute($near)['total']);
        $submission = $this->submitProfile($candidate, 'tutor');
        $this->decideProfile($reviewer, $submission, 'approved');
        self::assertSame(1, $this->search->execute($near)['total']);
        app(PublishProfile::class)->execute($candidate, $draft->refresh()->version, true);
        self::assertSame($draft->public_id, $this->search->execute($near)['tutors'][0]['publicId']);
        $candidate->forceFill(['suspended_at' => now()])->save();
        self::assertSame(1, $this->search->execute($near)['total']);
        $candidate->forceFill(['suspended_at' => null])->save();
        app(PublishProfile::class)->execute($candidate, $draft->refresh()->version, false);
        self::assertSame(1, $this->search->execute($near)['total']);
        app(PublishProfile::class)->execute($candidate, $draft->refresh()->version, true);
        $this->decideProfile($reviewer, $submission, 'revoked');
        self::assertSame(1, $this->search->execute($near)['total']);
        self::assertSame([], $this->search->execute([], null, [$draft->public_id])['tutors']);
        $this->assertDatabaseMissing('discovery_approvals', ['member_id' => $candidate->id]);
    }

    public function test_evidence_changes_and_retired_references_remove_eligibility_without_a_stale_projection(): void
    {
        $profile = $this->publishedTutor(User::factory()->create());
        $key = ['user_id' => $profile->user_id];
        $eligibility = app(TutorEligibility::class);
        self::assertTrue($eligibility->discoverable()->where($key)->exists());
        $qualifications = DB::table('tutor_qualifications')->where($key);
        $file = DB::table('media')->where('public_id', $qualifications->value('evidence_uuid'));
        DB::beginTransaction();
        $file->update(['status' => 'retired', 'delete_after' => now()]);
        self::assertSame(0, $this->search->execute()['total']);
        DB::rollBack();
        self::assertSame(1, $this->search->execute()['total']);
        DB::table('reference_values')->where('code', 'subjectMath')->update(['active' => false]);
        self::assertSame(0, $this->search->execute(['q' => 'Mathematics'])['total']);
        self::assertSame(1, $this->search->execute(['q' => 'Physics'])['total']);
        $qualifications->update(['title' => 'Unreviewed replacement']);
        self::assertSame(0, $this->search->execute()['total']);
        self::assertFalse($eligibility->discoverable()->where($key)->exists());
    }

    public function test_stable_distance_ties_and_price_order_do_not_lose_rows_or_scale_query_count(): void
    {
        $ids = [];
        foreach ([12000, 30000, 18000] as $rate) {
            $profile = $this->publishedTutor(User::factory()->create());
            $profile->forceFill(['rate_santim' => $rate])->save();
            $this->place($profile, 1000, 4000);
            $ids[] = $profile->public_id;
        }
        $near = ['area' => 'areaBahirDar', 'radius' => 3, 'sort' => 'nearest'];
        DB::flushQueryLog();
        DB::enableQueryLog();
        $first = $this->search->execute($near, perPage: 2);
        $next = $this->search->execute($near + ['page' => 2], perPage: 2);
        $all = $this->search->execute($near);
        self::assertCount(3, DB::getQueryLog());
        DB::disableQueryLog();
        self::assertSame(3, $first['total']);
        self::assertSame(2, $first['last']);
        self::assertSame(2, $next['page']);
        sort($ids);
        self::assertSame($ids, array_column([...$first['tutors'], ...$next['tutors']], 'publicId'));
        self::assertSame($ids, array_column($all['tutors'], 'publicId'));
        self::assertSame($first, $this->search->execute($near + ['page' => 900], perPage: 2));
        foreach (['low' => ['120.00', '180.00', '300.00'], 'high' => ['300.00', '180.00', '120.00']] as $sort => $order) {
            $page = $this->search->execute(['sort' => $sort, 'unit' => 'hour']);
            self::assertSame($order, array_column($page['tutors'], 'rate'));
        }
    }

    public function test_migration_backfills_verified_encrypted_evidence_and_skips_preexisting_drift(): void
    {
        $approved = $this->publishedTutor(User::factory()->create());
        $drift = $this->publishedTutor(User::factory()->create());
        $migration = require database_path('migrations/2026_12_27_030000_index_tutor_discovery.php');
        $migration->down();
        DB::table('tutor_qualifications')->where('user_id', $drift->user_id)->update(['field' => 'Changed after approval']);
        $migration->up();
        self::assertSame([$approved->public_id], array_column($this->search->execute()['tutors'], 'publicId'));
        $this->assertDatabaseCount('profile_submissions', 2);
    }
}
