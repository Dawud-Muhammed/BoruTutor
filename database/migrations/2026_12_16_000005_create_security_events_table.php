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
        Schema::create('security_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users', indexName: 'security_events_member_fk')->nullOnDelete();
            $table->uuid('request_id')->index('security_events_request');
            $table->string('event', 80);
            $table->timestampTz('created_at');
            $table->index(['user_id', 'created_at'], 'security_events_member_history');
        });
    }

    public function down(): void
    {
        if (DB::table('security_events')->exists()) {
            throw new LogicException('Preserve security evidence before rolling back.');
        }
        Schema::dropIfExists('security_events');
    }
};
