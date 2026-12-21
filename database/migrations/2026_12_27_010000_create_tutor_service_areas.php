<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE tutor_service_areas (
                user_id bigint PRIMARY KEY REFERENCES member_profiles(user_id) ON DELETE CASCADE,
                place varchar(48) NOT NULL CHECK (place ~ '^area[A-Za-z0-9]{1,44}$'),
                origin geography(Point,4326) NOT NULL CHECK (NOT ST_IsEmpty(origin::geometry) AND ST_IsValid(origin::geometry)),
                coverage_m integer NOT NULL CHECK(coverage_m BETWEEN 100 AND 50000),
                updated_at timestamptz NOT NULL DEFAULT now()
            );
            CREATE INDEX tutor_service_origin_gist ON tutor_service_areas USING gist(origin);
            SQL);
    }

    public function down(): void
    {
        if (DB::table('tutor_service_areas')->exists()) {
            throw new LogicException('Preserve tutor service coverage before rollback.');
        }
        DB::statement('DROP TABLE tutor_service_areas');
    }
};
