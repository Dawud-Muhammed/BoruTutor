<?php

declare(strict_types=1);

namespace Tests\Performance;

use App\Data\ServiceAreas;
use App\Models\ProfileSubmission;
use App\Models\User;
use App\Queries\ProfileData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LogicException;

/**
 * Search-only synthetic rows inside the test transaction. No physical documents,
 * demo accounts, external delivery or writes to the normal application.
 */
final readonly class TutorPopulation
{
    public function __construct(private User $reviewer) {}

    public function grow(int $from, int $to): void
    {
        if (! app()->environment('testing') || ! DB::transactionLevel() || $to > 5000
            || ! DB::scalar("SELECT current_database()='borututor_test' AND current_user='borututor_test' AND session_user='borututor_test'", [], false)) {
            throw new LogicException('This fixture requires the isolated test transaction.');
        }
        DB::insert(<<<'SQL'
            INSERT INTO users (name, mobile, mobile_verified_at, password)
            SELECT 'Example ' || lpad(n::text, 5, '0'), '+2517' || lpad(n::text, 8, '0'), now(), ?
            FROM generate_series(?::int, ?::int) n
            SQL, [Hash::make(Str::random(40)), $from + 1, $to]);

        DB::statement(<<<'SQL'
            CREATE TEMP TABLE cohort ON COMMIT DROP AS
            SELECT id, name, right(mobile, 8)::integer AS n FROM users
            WHERE mobile LIKE '+2517%' AND right(mobile, 8)::integer BETWEEN ? AND ?
            SQL, [$from + 1, $to]);

        // Keep the production constraints and approval triggers enabled.
        DB::unprepared(<<<'SQL'
            INSERT INTO member_profiles (user_id, version, display_name, headline, biography, rate_santim, unit, published)
            SELECT id, 1, name, 'Exam revision', 'Practice with diagrams.', (300 + n % 260) * 100,
                CASE WHEN n % 6 = 4 THEN 'session' ELSE 'hour' END, true FROM cohort;
            INSERT INTO tutor_subjects (user_id, subject, grade)
            SELECT id, CASE WHEN n % 3 = 0 THEN 'subjectPhysics' ELSE 'subjectMath' END, 'gradeTen' FROM cohort;
            INSERT INTO tutor_references (user_id, code)
            SELECT id, unnest(ARRAY['formatOnline','formatInPerson','areaNationwide','areaBahirDar',
                CASE WHEN n % 4 = 0 THEN 'teachEnglish' ELSE 'teachAmharic' END,
                CASE WHEN n % 5 = 0 THEN 'methodDiscussion' ELSE 'methodExamples' END,
                CASE WHEN n % 2 = 0 THEN 'supportCaptions' ELSE 'supportText' END])
            FROM cohort;
            INSERT INTO tutor_availability (user_id, day, starts, ends, format)
            SELECT id, 1, 540, 720, 'formatInPerson' FROM cohort UNION ALL
            SELECT id, 2, 900, 1080, 'formatOnline' FROM cohort;
            INSERT INTO tutor_experience (user_id, title, description, starts_on)
            SELECT id, 'Practice class', 'Revision sessions', '2022-01-01' FROM cohort;
            INSERT INTO media (public_id, owner_id, purpose, visibility, status, disk, storage_key, mime_type,
                byte_size, sha256, width, height, retain_until)
            SELECT gen_random_uuid(), id, 'tutor_evidence', 'private', 'active', 'private-media',
                'evidence/' || lpad(n::text,48,'0') || '.enc', 'image/jpeg', 1024, repeat('a',64), 720, 240, 'infinity'
            FROM cohort;
            INSERT INTO tutor_qualifications (user_id, title, institution, evidence_uuid)
            SELECT c.id, 'Training', 'Practice College', m.public_id FROM cohort c JOIN media m ON c.id=m.owner_id;
            INSERT INTO review_records (queue_id, subject_id, title, consent, profile_kind)
            SELECT q.id, c.id, c.name, true, 'tutor'
            FROM cohort c CROSS JOIN review_queues q WHERE q.name='queueTutorCredentials';
            SQL);

        // A reproducible local cluster and a wider set of service points out to 20 km.
        [$lat, $lng] = ServiceAreas::POINTS['areaBahirDar'];
        DB::insert(<<<'SQL'
            INSERT INTO tutor_service_areas (user_id, place, origin, coverage_m)
            SELECT id, 'areaBahirDar', ST_Project(ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography,
                CASE WHEN n<=12 THEN n*70 ELSE n*1091 % 20000 END, radians(90 + n*37 % 180)), 10000
            FROM cohort
            SQL, [$lng, $lat]);
        $this->approve();
        DB::statement('DROP TABLE pg_temp.cohort');
        DB::statement('ANALYZE member_profiles, users, tutor_subjects, tutor_references, tutor_availability,
            tutor_service_areas, media, tutor_qualifications, profile_submissions, profile_decisions, review_records, discovery_approvals');
    }

    private function approve(): void
    {
        $records = DB::table('review_records as r')->join('cohort as c', 'r.subject_id', 'c.id')
            ->select('r.id', 'c.id as user_id', 'c.name')->orderBy('r.id');
        $records->chunk(200, static function ($rows): void {
            $claims = app(ProfileData::class)->qualificationsByUser($rows->pluck('user_id')->all());
            $submissions = [];
            foreach ($rows as $row) {
                $submission = new ProfileSubmission;
                $submission->snapshot = ['qualifications' => $claims[$row->user_id]];
                $submissions[] = [
                    'record_id' => $row->id, 'kind' => 'tutor', 'revision' => 1, 'display_name' => $row->name,
                    'snapshot' => $submission->getAttributes()['snapshot'],
                ];
            }
            DB::table('profile_submissions')->insert($submissions);
        });
        DB::insert(<<<'SQL'
            INSERT INTO profile_decisions(submission_id, actor_id, decision, feedback)
            SELECT s.id, ?, 'approved', 'Performance fixture' FROM profile_submissions s
            JOIN review_records r ON s.record_id=r.id JOIN cohort c ON c.id=r.subject_id
            SQL, [$this->reviewer->id]);
    }
}
