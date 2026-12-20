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
        Schema::create('translation_sources', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 30);
            $table->string('reference', 64);
            $table->string('field', 30);
            $table->foreignId('owner_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->index('owner_id');
            $table->uuid('revision')->default(DB::raw('gen_random_uuid()'));
            $table->string('language', 2)->nullable();
            $table->text('original');
            $table->text('protected_terms')->nullable();
            $table->boolean('published')->default(false);
            $table->boolean('public')->default(false);
            $table->boolean('allow_external')->default(false);
            $table->timestamps();
            $table->unique(['kind', 'reference', 'field'], 'translation_source_identity');
            $table->unique(['id', 'revision'], 'translation_current_revision');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE translation_sources
            ADD CONSTRAINT translation_source_kind CHECK (
                kind IN ('demo', 'live_sample') AND field IN ('bio', 'request', 'description')
            ),
            ADD CONSTRAINT translation_source_language CHECK (language IN ('en','am','om','ti','so','aa')),
            ADD CONSTRAINT translation_source_visibility CHECK (public OR owner_id IS NOT NULL)
        SQL);
    }

    public function down(): void
    {
        if (DB::table('translation_sources')->exists()) {
            throw new LogicException('Preserve translation sources before rolling back.');
        }
        Schema::drop('translation_sources');
    }
};
