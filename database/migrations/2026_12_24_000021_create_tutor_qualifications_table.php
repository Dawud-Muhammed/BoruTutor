<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE tutor_qualifications (
                id bigserial PRIMARY KEY,
                user_id bigint NOT NULL REFERENCES member_profiles ON DELETE CASCADE,
                title varchar(120) NOT NULL, institution varchar(120) NOT NULL, field varchar(120), completed_on date,
                evidence_uuid uuid UNIQUE,
                FOREIGN KEY (evidence_uuid,user_id) REFERENCES media(public_id,owner_id) DEFERRABLE INITIALLY DEFERRED,
                UNIQUE NULLS NOT DISTINCT (user_id,title,institution,field,completed_on) DEFERRABLE INITIALLY DEFERRED
            );
            SQL);
    }

    public function down(): void
    {
        if (DB::table('tutor_qualifications')->exists()) {
            throw new LogicException('Preserve tutor_qualifications before rollback.');
        }
        DB::statement('DROP TABLE tutor_qualifications');
    }
};
