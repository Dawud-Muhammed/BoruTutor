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
        Schema::create('ai_usage', function (Blueprint $table): void {
            $table->id();
            $table->string('feature', 12);
            $table->char('owner', 64);
            $table->char('operation', 64)->unique();
            $table->string('model', 120);
            $table->string('status', 16);
            $table->integer('input_tokens')->nullable();
            $table->integer('output_tokens')->nullable();
            $table->bigInteger('cost_micros');
            $table->timestampTz('created_at')->index();
            $table->index(['owner', 'feature', 'created_at']);
        });
        DB::statement("ALTER TABLE ai_usage
            ADD CONSTRAINT ai_usage_feature CHECK (feature IN ('assistant','translation')),
            ADD CONSTRAINT ai_usage_status CHECK (status IN ('reserved','succeeded','unavailable','invalid','unsafe','stopped','limit','busy','duplicate')),
            ADD CONSTRAINT ai_usage_bounds CHECK (cost_micros >= 0 AND input_tokens >= 0 AND output_tokens >= 0)");
    }

    public function down(): void
    {
        if (DB::table('ai_usage')->exists()) {
            throw new LogicException('Preserve AI usage before rollback.');
        }
        Schema::drop('ai_usage');
    }
};
