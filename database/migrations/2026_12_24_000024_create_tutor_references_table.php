<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE tutor_references (
                user_id bigint NOT NULL REFERENCES member_profiles ON DELETE CASCADE,
                code varchar(48) NOT NULL REFERENCES reference_values(code) CHECK (code ~ '^(teach|method|area|format|support)'),
                PRIMARY KEY (user_id,code)
            );
            SQL);
    }

    public function down(): void
    {
        if (DB::table('tutor_references')->exists()) {
            throw new LogicException('Preserve tutor_references before rollback.');
        }
        DB::statement('DROP TABLE tutor_references');
    }
};
