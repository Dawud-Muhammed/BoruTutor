<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE tutor_experience (
                id bigserial PRIMARY KEY, user_id bigint NOT NULL REFERENCES member_profiles ON DELETE CASCADE,
                title varchar(120) NOT NULL, description varchar(800), starts_on date, ends_on date,
                CHECK (ends_on IS NULL OR (starts_on IS NOT NULL AND starts_on<=ends_on)),
                UNIQUE NULLS NOT DISTINCT (user_id,title,starts_on,ends_on)
            );
            SQL);
    }

    public function down(): void
    {
        if (DB::table('tutor_experience')->exists()) {
            throw new LogicException('Preserve tutor_experience before rollback.');
        }
        DB::statement('DROP TABLE tutor_experience');
    }
};
