<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE users
                ADD COLUMN category varchar(10) NOT NULL DEFAULT 'member',
                ADD COLUMN access_version int NOT NULL DEFAULT 0,
                ADD CONSTRAINT users_category_valid CHECK (category IN ('member','staff','owner')),
                ADD CONSTRAINT users_access_version_valid CHECK (access_version >= 0),
                ADD CONSTRAINT users_social_member_only CHECK (category = 'member' OR google_id_hash IS NULL),
                ADD CONSTRAINT users_id_category_unique UNIQUE (id,category)
            SQL);
        DB::statement("CREATE INDEX users_operations_idx ON users (category, id) WHERE category <> 'member'");
        DB::statement(<<<'SQL'
            ALTER TABLE auth_challenges
                DROP CONSTRAINT challenge_purpose_valid,
                ADD CONSTRAINT challenge_purpose_valid CHECK (purpose IN ('registration','legacy','recovery','change','invitation'))
            SQL);
    }

    public function down(): void
    {
        if (DB::table('users')->where('category', '<>', 'member')->orWhere('access_version', '<>', 0)->exists()
            || DB::table('auth_challenges')->where('purpose', 'invitation')->exists()) {
            throw new LogicException('Preserve privileged accounts, access history and invitations before rolling back.');
        }

        DB::statement(<<<'SQL'
            ALTER TABLE auth_challenges
                DROP CONSTRAINT challenge_purpose_valid,
                ADD CONSTRAINT challenge_purpose_valid CHECK (purpose IN ('registration','legacy','recovery','change'))
            SQL);
        DB::statement('ALTER TABLE users DROP COLUMN category, DROP COLUMN access_version');
    }
};
