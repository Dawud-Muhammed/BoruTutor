<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE agreement_conditions (
                version integer PRIMARY KEY CHECK (version > 0),
                terms text NOT NULL CHECK (char_length(btrim(terms)) BETWEEN 30 AND 1500),
                published_by bigint NOT NULL,
                publisher_category varchar(16) NOT NULL CHECK (publisher_category = 'owner'),
                published_at timestamptz NOT NULL DEFAULT now(),
                FOREIGN KEY (published_by, publisher_category) REFERENCES users(id, category) ON DELETE RESTRICT
            );

            CREATE TABLE tutor_payout_destinations (
                tutor_id bigint NOT NULL,
                tutor_category varchar(16) NOT NULL CHECK (tutor_category = 'member'),
                version integer NOT NULL CHECK (version > 0),
                encrypted_phone text CHECK (char_length(encrypted_phone) BETWEEN 100 AND 2048),
                registered_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (tutor_id, version),
                FOREIGN KEY (tutor_id, tutor_category) REFERENCES users(id, category) ON DELETE RESTRICT
            );

            CREATE TRIGGER agreement_conditions_immutable BEFORE UPDATE OR DELETE OR TRUNCATE ON agreement_conditions
            FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_tutoring_terms();
            CREATE TRIGGER payout_destination_immutable BEFORE UPDATE OR DELETE OR TRUNCATE ON tutor_payout_destinations
            FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_tutoring_terms();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('agreement_conditions')->exists() || DB::table('tutor_payout_destinations')->exists()) {
            throw new LogicException('Preserve commercial history before rollback.');
        }
        DB::statement('DROP TABLE tutor_payout_destinations, agreement_conditions');
    }
};
