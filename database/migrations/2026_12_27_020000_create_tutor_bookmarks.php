<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE tutor_bookmarks (
                user_id bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                tutor_id bigint NOT NULL REFERENCES member_profiles(user_id) ON DELETE CASCADE,
                created_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (user_id, tutor_id)
            );
            CREATE INDEX tutor_bookmarks_recent ON tutor_bookmarks (user_id, created_at DESC, tutor_id);
            CREATE INDEX tutor_bookmarks_target ON tutor_bookmarks (tutor_id);
            SQL);
    }

    public function down(): void
    {
        if (DB::table('tutor_bookmarks')->exists()) {
            throw new LogicException('Preserve private saved tutors before rollback.');
        }
        DB::statement('DROP TABLE tutor_bookmarks');
    }
};
