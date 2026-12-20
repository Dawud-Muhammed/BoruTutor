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
        Schema::create('content_translations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('source_id');
            $table->uuid('revision');
            $table->foreign(['source_id', 'revision'], 'translation_revision_fk')
                ->references(['id', 'revision'])->on('translation_sources')->cascadeOnDelete();
            $table->string('target', 2);
            $table->unique(['source_id', 'target'], 'translation_target_unique');
            $table->string('status', 12);
            $table->string('origin', 12);
            $table->text('text')->nullable();
            $table->string('detected', 8)->nullable();
            $table->string('provider', 24)->nullable();
            $table->string('model')->nullable();
            $table->string('failure', 24)->nullable();
            $table->smallInteger('attempts')->default(0);
            $table->timestamps();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE content_translations
            ADD CONSTRAINT translation_target CHECK (target IN ('en','am','om','ti','so','aa')),
            ADD CONSTRAINT translation_detected CHECK (detected IN ('en','am','om','ti','so','aa','mixed','unknown')),
            ADD CONSTRAINT translation_origin CHECK (
                (origin IN ('author','approved') AND status = 'ready' AND provider IS NULL)
                OR (origin = 'ai' AND provider IS NOT NULL AND model IS NOT NULL)
            ),
            ADD CONSTRAINT translation_attempts CHECK (attempts BETWEEN 0 AND 3),
            ADD CONSTRAINT translation_state CHECK (
                status IN ('pending','working','ready','failed')
                AND (status = 'ready') = (text IS NOT NULL)
                AND (status = 'failed') = (failure IS NOT NULL)
            )
        SQL);
        // Invalidate even when moderation or ownership changes bypass Eloquent.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION borututor_invalidate_source_translations() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                DELETE FROM content_translations WHERE source_id = OLD.id;
                NEW.revision := gen_random_uuid();
                RETURN NEW;
            END $$;
            CREATE TRIGGER translation_source_changed
            BEFORE UPDATE OF kind, reference, field, revision, owner_id, original, protected_terms,
                language, published, public, allow_external ON translation_sources
            FOR EACH ROW EXECUTE FUNCTION borututor_invalidate_source_translations()
        SQL);
    }

    public function down(): void
    {
        if (DB::table('content_translations')->exists()) {
            throw new LogicException('Preserve cached translations before rolling back.');
        }
        DB::statement('DROP TRIGGER translation_source_changed ON translation_sources');
        DB::statement('DROP FUNCTION borututor_invalidate_source_translations()');
        Schema::drop('content_translations');
    }
};
