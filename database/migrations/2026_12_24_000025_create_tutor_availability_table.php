<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE tutor_availability (
                user_id bigint NOT NULL REFERENCES member_profiles ON DELETE CASCADE,
                day smallint NOT NULL CHECK(day BETWEEN 1 AND 7),
                starts smallint NOT NULL CHECK (starts>=0), ends smallint NOT NULL CHECK(ends<=1439 AND starts<ends),
                format varchar(48) NOT NULL CHECK(format IN ('formatOnline','formatInPerson')),
                FOREIGN KEY (user_id,format) REFERENCES tutor_references(user_id,code) ON DELETE CASCADE,
                PRIMARY KEY(user_id,day,starts),
                EXCLUDE USING gist (user_id WITH =, day WITH =, int4range(starts::int,ends::int,'[)') WITH &&)
            );
            SQL);
    }

    public function down(): void
    {
        if (DB::table('tutor_availability')->exists()) {
            throw new LogicException('Preserve tutor_availability before rollback.');
        }
        DB::statement('DROP TABLE tutor_availability');
    }
};
