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
        Schema::create('assistant_messages', static function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('conversation_id')->constrained('assistant_conversations', indexName: 'assistant_conversation_fk')->cascadeOnDelete();
            $table->string('role', 9);
            $table->char('locale', 2);
            $table->text('content');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['conversation_id', 'id'], 'assistant_turns_idx');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE assistant_messages
                ADD CONSTRAINT assistant_role_valid CHECK (role IN ('user','assistant')),
                ADD CONSTRAINT assistant_locale_valid CHECK (locale IN ('en','am','om','ti','so','aa'))
        SQL);
    }

    public function down(): void
    {
        if (DB::table('assistant_messages')->exists()) {
            throw new LogicException('Preserve messages before rolling back.');
        }
        Schema::drop('assistant_messages');
    }
};
