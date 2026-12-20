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
        Schema::table('assistant_messages', function (Blueprint $table): void {
            $table->string('provider', 12)->nullable();
        });
        Schema::table('ai_usage', function (Blueprint $table): void {
            $table->string('mode', 16)->default('legacy')->index();
            $table->string('failure', 24)->nullable();
            $table->char('request_ref', 16)->nullable();
            foreach (['cached_tokens', 'write_tokens', 'reasoning_tokens', 'first_event_ms', 'duration_ms', 'deltas'] as $column) {
                $table->integer($column)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (DB::table('ai_usage')->where('mode', '!=', 'legacy')->exists() || DB::table('assistant_messages')->whereNotNull('provider')->exists()) {
            throw new LogicException('Preserve AI accounting and reply provenance.');
        }
        Schema::table('ai_usage', static fn (Blueprint $table) => $table->dropColumn([
            'mode', 'failure', 'request_ref', 'cached_tokens', 'write_tokens', 'reasoning_tokens', 'first_event_ms', 'duration_ms', 'deltas',
        ]));
        Schema::table('assistant_messages', static fn (Blueprint $table) => $table->dropColumn('provider'));
    }
};
