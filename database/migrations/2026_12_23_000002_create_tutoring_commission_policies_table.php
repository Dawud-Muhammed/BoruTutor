<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only published versions are persisted. The greatest version is active.
        Schema::create('tutoring_commission_policies', static function (Blueprint $table): void {
            $table->integer('version')->primary();
            $table->smallInteger('rate_bps');
            $table->string('rounding', 12);
            $table->string('currency', 3);
            $table->string('basis', 24);
            $table->string('method', 24);
            $table->string('recipient', 16);
            $table->string('payment_route', 32);
            $table->string('reason', 16);
            $table->foreignId('published_by');
            $table->string('publisher_category', 16);
            $table->foreign(['published_by', 'publisher_category'], 'tutoring_policy_owner_fk')
                ->references(['id', 'category'])->on('users')->restrictOnDelete();
            $table->timestampTz('published_at');
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE tutoring_commission_policies ADD CONSTRAINT tutoring_policy_terms_valid CHECK (
                version > 0 AND rate_bps BETWEEN 0 AND 10000 AND rounding IN ('half_up','floor','ceiling')
                AND currency = 'ETB' AND basis = 'booking_total' AND method = 'percentage'
                AND recipient = 'tutor' AND payment_route = 'mpesa_c2b_b2c'
                AND publisher_category = 'owner' AND reason IN ('team','coverage','security','correction','other')
            );
            CREATE OR REPLACE FUNCTION borututor_preserve_tutoring_terms() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Published tutoring policies are immutable';
            END;
            $$;
            CREATE TRIGGER tutoring_policy_append_only BEFORE UPDATE OR DELETE OR TRUNCATE ON tutoring_commission_policies
            FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_tutoring_terms();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('tutoring_commission_policies')->exists()) {
            throw new LogicException('Preserve all published tutoring policies before rolling back.');
        }
        Schema::drop('tutoring_commission_policies');
        DB::statement('DROP FUNCTION borututor_preserve_tutoring_terms()');
    }
};
