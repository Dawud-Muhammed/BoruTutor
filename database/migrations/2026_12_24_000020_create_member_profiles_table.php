<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE member_profiles (
                user_id bigint PRIMARY KEY,
                category varchar(16) NOT NULL DEFAULT 'member' CHECK (category='member'),
                FOREIGN KEY (user_id,category) REFERENCES users(id,category) ON DELETE CASCADE,
                public_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
                version integer NOT NULL DEFAULT 0 CHECK (version>=0),
                display_name varchar(80), introduction varchar(400), headline varchar(140), biography varchar(1800),
                rate_santim bigint CHECK (rate_santim BETWEEN 1 AND 999999999999999),
                unit varchar(10) CHECK (unit IN ('hour','week','month','session')),
                CHECK ((unit IS NULL) = (rate_santim IS NULL)),
                timezone varchar(80) NOT NULL DEFAULT 'Africa/Addis_Ababa',
                published boolean NOT NULL DEFAULT false,
                portrait_revision bigint CHECK (portrait_revision>0),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now()
            );
            SQL);
    }

    public function down(): void
    {
        if (DB::table('member_profiles')->exists()) {
            throw new LogicException('Preserve member_profiles before rollback.');
        }
        DB::statement('DROP TABLE member_profiles');
    }
};
