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
        Schema::create('assistant_conversations', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('owner', 64);
            $table->foreignId('user_id')->nullable()->index()->constrained(indexName: 'assistant_member_fk')->cascadeOnDelete();
            $table->text('title');
            $table->timestampTz('expires_at')->index();
            $table->timestampsTz(6);
            $table->index(['owner', 'updated_at'], 'assistant_history_idx');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE assistant_conversations ADD CONSTRAINT assistant_owner_valid CHECK (
                owner ~ '^[01][0-9a-f]{63}$' AND
                (left(owner, 1) = '1') = (user_id IS NOT NULL)
            )
        SQL);
    }

    public function down(): void
    {
        if (DB::table('assistant_conversations')->exists()) {
            throw new LogicException('Preserve conversations before rolling back.');
        }
        Schema::drop('assistant_conversations');
    }
};
