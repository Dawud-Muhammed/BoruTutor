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
        Schema::create('auth_commands', function (Blueprint $table): void {
            $table->uuid('operation_id')->primary();
            $table->char('fingerprint', 64);
            $table->foreignId('challenge_id')->nullable()
                ->constrained('auth_challenges', indexName: 'command_challenge_fk')->cascadeOnDelete();
            $table->index('challenge_id', 'command_challenge_idx');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('auth_commands')->exists()) {
            throw new LogicException('Preserve authentication retry records before rolling back.');
        }

        Schema::dropIfExists('auth_commands');
    }
};
