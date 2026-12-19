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
        Schema::create('sms_outbox_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('challenge_id')->constrained('auth_challenges', indexName: 'sms_challenge_fk')->cascadeOnDelete();
            $table->unique('challenge_id', 'sms_one_per_challenge');
            $table->uuid('request_id');
            $table->string('locale', 8);
            $table->string('status', 16)->default('pending');
            $table->text('code')->nullable();
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE sms_outbox_messages ADD CONSTRAINT sms_payload_lifetime CHECK (
                (status IN ('pending', 'sending') AND code IS NOT NULL)
                OR (status IN ('delivered', 'suppressed', 'failed', 'uncertain') AND code IS NULL)
            )
        SQL);
        DB::statement(<<<'SQL'
            CREATE INDEX sms_waiting_idx ON sms_outbox_messages (updated_at)
                WHERE status IN ('pending', 'sending')
        SQL);
    }

    public function down(): void
    {
        if (DB::table('sms_outbox_messages')->exists()) {
            throw new LogicException('Preserve SMS delivery history before rolling back.');
        }

        Schema::dropIfExists('sms_outbox_messages');
    }
};
