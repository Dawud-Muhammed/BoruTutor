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
        Schema::create('auth_challenges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained(indexName: 'challenge_user_fk')->cascadeOnDelete();
            $table->integer('session_version');
            $table->string('purpose', 16);
            $table->text('destination');
            $table->char('flow_hash', 64);
            $table->char('code_hash', 64);
            $table->smallInteger('attempts')->default(0);
            $table->smallInteger('max_attempts');
            $table->smallInteger('resends')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->char('grant_hash', 64)->nullable();
            $table->timestamp('grant_expires_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'purpose'], 'challenge_user_purpose_idx');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE auth_challenges
                ADD CONSTRAINT challenge_purpose_valid CHECK (purpose IN ('registration','legacy','recovery','change')),
                ADD CONSTRAINT challenge_counters_valid CHECK (
                    max_attempts > 0 AND attempts BETWEEN 0 AND max_attempts AND resends >= 0 AND session_version >= 0
                ),
                ADD CONSTRAINT challenge_grant_valid CHECK (
                    (grant_hash IS NULL AND grant_expires_at IS NULL)
                    OR (purpose = 'recovery' AND consumed_at IS NOT NULL AND invalidated_at IS NULL
                        AND grant_hash IS NOT NULL AND grant_expires_at IS NOT NULL)
                )
            SQL);
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX challenge_one_current_per_purpose ON auth_challenges (user_id, purpose)
            WHERE invalidated_at IS NULL AND (consumed_at IS NULL OR grant_hash IS NOT NULL)
            SQL);
    }

    public function down(): void
    {
        if (DB::table('auth_challenges')->exists()) {
            throw new LogicException('Preserve verification and recovery history before rolling back.');
        }

        Schema::dropIfExists('auth_challenges');
    }
};
