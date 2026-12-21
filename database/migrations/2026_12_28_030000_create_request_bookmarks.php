<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE request_bookmarks (
                user_id bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                request_id bigint NOT NULL REFERENCES tutoring_requests(id) ON DELETE CASCADE,
                created_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (user_id, request_id)
            );
            CREATE INDEX request_bookmarks_recent ON request_bookmarks (user_id, created_at DESC, request_id);
            CREATE INDEX request_bookmarks_target ON request_bookmarks (request_id);
        SQL);
    }

    public function down(): void
    {
        if (DB::table('request_bookmarks')->exists()) {
            throw new LogicException('Preserve saved requests before rollback.');
        }
        DB::unprepared('DROP TABLE request_bookmarks');
    }
};
