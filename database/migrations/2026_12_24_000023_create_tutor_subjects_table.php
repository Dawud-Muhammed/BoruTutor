<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE tutor_subjects (
                user_id bigint NOT NULL REFERENCES member_profiles ON DELETE CASCADE,
                subject varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (subject LIKE 'subject%'),
                grade varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (grade LIKE 'grade%'),
                PRIMARY KEY (user_id,subject,grade)
            );
            SQL);
    }

    public function down(): void
    {
        if (DB::table('tutor_subjects')->exists()) {
            throw new LogicException('Preserve tutor_subjects before rollback.');
        }
        DB::statement('DROP TABLE tutor_subjects');
    }
};
