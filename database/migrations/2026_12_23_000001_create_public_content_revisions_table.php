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
        Schema::create('public_content_revisions', static function (Blueprint $table): void {
            $table->id();
            $table->string('locale', 2);
            $table->integer('version');
            $table->jsonb('fields');
            $table->jsonb('popular');
            $table->foreignId('creator_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('editor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('publisher_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('restored_from')->nullable()->constrained('public_content_revisions')->restrictOnDelete();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
            $table->timestampTz('published_at')->nullable();
            $table->unique(['locale', 'version'], 'content_locale_version');
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE public_content_revisions
                ADD CONSTRAINT content_language CHECK (locale IN ('en','am','om','ti','so','aa')),
                ADD CONSTRAINT content_structure CHECK (
                    version > 0 AND jsonb_typeof(fields) = 'object' AND
                    jsonb_typeof(popular) = 'array' AND jsonb_array_length(popular) <= 3
                ),
                ADD CONSTRAINT content_provenance CHECK (
                    (creator_id IS NULL AND editor_id IS NULL AND publisher_id IS NULL
                      AND version = 1 AND published_at IS NOT NULL AND restored_from IS NULL)
                    OR
                    (creator_id IS NOT NULL AND editor_id IS NOT NULL
                      AND (publisher_id IS NULL) = (published_at IS NULL)
                      AND (restored_from IS NULL OR published_at IS NOT NULL))
                );
            CREATE UNIQUE INDEX content_single_draft ON public_content_revisions (locale) WHERE published_at IS NULL;
            CREATE OR REPLACE FUNCTION borututor_preserve_content() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP <> 'UPDATE' OR OLD.published_at IS NOT NULL
                   OR NEW.id <> OLD.id OR NEW.locale <> OLD.locale OR NEW.version <> OLD.version + 1
                   OR NEW.creator_id IS DISTINCT FROM OLD.creator_id OR NEW.created_at <> OLD.created_at
                   OR (NEW.published_at IS NOT NULL AND (NEW.fields <> OLD.fields OR NEW.popular <> OLD.popular))
                THEN
                    RAISE EXCEPTION 'Invalid public content revision transition';
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER preserve_content BEFORE UPDATE OR DELETE ON public_content_revisions
                FOR EACH ROW EXECUTE FUNCTION borututor_preserve_content();
            CREATE TRIGGER preserve_content_history BEFORE TRUNCATE ON public_content_revisions
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_content();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('public_content_revisions')->whereNotNull('creator_id')->exists()) {
            throw new LogicException('Preserve edited content and publication history before rolling back.');
        }
        Schema::drop('public_content_revisions');
        DB::statement('DROP FUNCTION borututor_preserve_content()');
    }
};
