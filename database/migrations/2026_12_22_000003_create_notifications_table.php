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
        Schema::create('notifications', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type', 64);
            $table->string('notifiable_type', 64);
            $table->foreignId('notifiable_id')->constrained('users')->cascadeOnDelete();
            $table->jsonb('data');
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz(6);
            $table->index(['notifiable_id', 'created_at', 'id'], 'notifications_history');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE notifications
                ADD CONSTRAINT notifications_account_only CHECK (notifiable_type = 'App\Models\User'),
                ADD CONSTRAINT notifications_supported CHECK (type IN ('photo.updated','photo.removed') AND data = '[]'::jsonb)
            SQL);
        DB::statement('CREATE INDEX notifications_unread ON notifications (notifiable_id) WHERE read_at IS NULL');
    }

    public function down(): void
    {
        if (DB::table('notifications')->exists()) {
            throw new LogicException('Preserve notification history before rolling back.');
        }
        Schema::drop('notifications');
    }
};
