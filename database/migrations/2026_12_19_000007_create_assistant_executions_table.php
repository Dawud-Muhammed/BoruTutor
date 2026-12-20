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
        Schema::create('assistant_executions', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('message_id')->constrained('assistant_messages', indexName: 'assistant_reply_fk')->cascadeOnDelete();
            $table->string('tool', 32);
            $table->text('appearance')->nullable();
            $table->bigInteger('revision')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('executed_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['message_id', 'tool'], 'assistant_tool_once');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE assistant_executions ADD CONSTRAINT assistant_execution_valid CHECK (
                (tool IN ('navigation','help') AND revision IS NULL AND appearance IS NULL AND expires_at IS NULL AND executed_at IS NOT NULL)
                OR (tool = 'prepare_appearance' AND revision IS NOT NULL AND revision >= 0 AND appearance IS NOT NULL
                    AND expires_at IS NOT NULL AND (executed_at IS NULL OR executed_at < expires_at))
            )
        SQL);
    }

    public function down(): void
    {
        if (DB::table('assistant_executions')->exists()) {
            throw new LogicException('Preserve tool history before rolling back.');
        }
        Schema::drop('assistant_executions');
    }
};
