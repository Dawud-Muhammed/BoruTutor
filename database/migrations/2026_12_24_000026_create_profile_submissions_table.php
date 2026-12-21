<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE profile_submissions (
                id bigserial PRIMARY KEY,
                record_id bigint NOT NULL REFERENCES review_records(id),
                kind varchar(8) NOT NULL CHECK(kind IN ('basic','tutor')),
                revision integer NOT NULL CHECK(revision>0),
                display_name varchar(80) NOT NULL,
                snapshot text NOT NULL,
                status varchar(12) NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','approved','rejected','revoked','invalidated')),
                submitted_at timestamptz NOT NULL DEFAULT now(), UNIQUE(record_id,revision)
            );
            CREATE UNIQUE INDEX one_active_submission ON profile_submissions(record_id) WHERE status IN ('pending','approved');
            CREATE INDEX submission_status_id ON profile_submissions(status,id DESC);
            ALTER TABLE review_records ADD COLUMN profile_kind varchar(8) CHECK (profile_kind IN ('basic','tutor'));
            CREATE UNIQUE INDEX profile_queue_subject ON review_records(subject_id,profile_kind) WHERE profile_kind IS NOT NULL;
            SQL);
    }

    public function down(): void
    {
        if (DB::table('profile_submissions')->exists()) {
            throw new LogicException('Preserve profile_submissions before rollback.');
        }
        DB::statement('ALTER TABLE review_records DROP COLUMN profile_kind');
        DB::statement('DROP TABLE profile_submissions');
    }
};
