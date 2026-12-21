<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MEDIA = <<<'SQL'
        (purpose = 'profile_photo' AND visibility = 'private'
            AND disk = 'private-media' AND mime_type = 'image/jpeg'
            AND storage_key ~ '^photos/[a-f0-9]{48}[.]jpg$'
            AND width = 256 AND height = 256 AND byte_size BETWEEN 1 AND 262144
            AND sha256 ~ '^[a-f0-9]{64}$')
        OR (purpose = 'tutor_evidence' AND visibility = 'private'
            AND disk = 'private-media' AND mime_type = 'image/jpeg'
            AND storage_key ~ '^evidence/[a-f0-9]{48}[.]enc$'
            AND width BETWEEN 1 AND 8192 AND height BETWEEN 1 AND 8192
            AND width::bigint * height <= 12000000 AND byte_size BETWEEN 1 AND 16777216
            AND sha256 ~ '^[a-f0-9]{64}$')
        SQL;

    public function up(): void
    {
        $existing = self::MEDIA;
        DB::statement(<<<SQL
            ALTER TABLE media DROP CONSTRAINT media_private_format,
            ADD CONSTRAINT media_private_format CHECK ($existing OR (
                purpose = 'branding' AND visibility = 'private' AND disk = 'private-media'
                AND ((mime_type = 'image/png' AND storage_key ~ '^branding/[a-f0-9]{48}[.]png$')
                  OR (mime_type = 'image/webp' AND storage_key ~ '^branding/[a-f0-9]{48}[.]webp$'))
                AND (width, height) IN ((32,32),(64,64),(256,256),(480,400),(1374,1145))
                AND byte_size BETWEEN 1 AND 8388608 AND sha256 ~ '^[a-f0-9]{64}$'
            ))
            SQL);
        Schema::create('branding_revisions', static function (Blueprint $table): void {
            $table->id();
            $table->integer('version')->unique();
            $table->foreignId('creator_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('publisher_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('restored_from')->nullable()->constrained('branding_revisions')->restrictOnDelete();
            $table->timestampsTz();
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('discarded_at')->nullable();
            foreach (['logo', 'dark_logo', 'favicon', 'favicon_small', 'hero', 'hero_small', 'hero_png', 'dark_hero', 'dark_hero_small', 'dark_hero_png'] as $asset) {
                $table->uuid($asset)->nullable()->index();
                $table->foreign($asset)->references('public_id')->on('media')->restrictOnDelete();
            }
        });
        DB::unprepared(<<<'SQL'
            ALTER TABLE branding_revisions ADD CONSTRAINT branding_valid CHECK (
                version > 0 AND (publisher_id IS NULL) = (published_at IS NULL)
                AND (restored_from IS NULL OR published_at IS NOT NULL)
                AND (published_at IS NULL OR discarded_at IS NULL)
                AND (favicon IS NULL) = (favicon_small IS NULL)
                AND (hero IS NULL) = (hero_small IS NULL) AND (hero IS NULL) = (hero_png IS NULL)
                AND (dark_hero IS NULL) = (dark_hero_small IS NULL) AND (dark_hero IS NULL) = (dark_hero_png IS NULL)
            );
            CREATE UNIQUE INDEX branding_single_draft ON branding_revisions ((true))
                WHERE published_at IS NULL AND discarded_at IS NULL;
            CREATE INDEX branding_history ON branding_revisions (version DESC) WHERE published_at IS NOT NULL;
            CREATE OR REPLACE FUNCTION borututor_preserve_branding() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                asset uuid;
            BEGIN
                IF TG_OP = 'DELETE' OR (TG_OP = 'UPDATE' AND (
                    OLD.published_at IS NOT NULL OR OLD.discarded_at IS NOT NULL OR NEW.id <> OLD.id
                    OR NEW.version <> OLD.version + 1 OR NEW.creator_id <> OLD.creator_id
                    OR (NEW.published_at IS NOT NULL AND
                       (NEW.logo, NEW.dark_logo, NEW.favicon, NEW.favicon_small, NEW.hero, NEW.hero_small, NEW.hero_png,
                        NEW.dark_hero, NEW.dark_hero_small, NEW.dark_hero_png)
                       IS DISTINCT FROM
                       (OLD.logo, OLD.dark_logo, OLD.favicon, OLD.favicon_small, OLD.hero, OLD.hero_small, OLD.hero_png,
                        OLD.dark_hero, OLD.dark_hero_small, OLD.dark_hero_png))
                )) THEN
                    RAISE EXCEPTION 'Invalid branding transition';
                END IF;
                FOREACH asset IN ARRAY ARRAY[NEW.logo, NEW.dark_logo, NEW.favicon, NEW.favicon_small, NEW.hero,
                    NEW.hero_small, NEW.hero_png, NEW.dark_hero, NEW.dark_hero_small, NEW.dark_hero_png] LOOP
                    IF asset IS NOT NULL AND (NEW.discarded_at IS NOT NULL OR NOT EXISTS (
                        SELECT FROM media WHERE public_id = asset AND purpose = 'branding'
                        AND owner_id = NEW.creator_id AND status = 'active'
                    )) THEN
                        RAISE EXCEPTION 'Invalid brand asset';
                    END IF;
                END LOOP;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER preserve_branding BEFORE INSERT OR UPDATE OR DELETE ON branding_revisions
                FOR EACH ROW EXECUTE FUNCTION borututor_preserve_branding();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('branding_revisions')->exists() || DB::table('media')->where('purpose', 'branding')->exists()) {
            throw new LogicException('Cannot discard branding history or private assets.');
        }
        Schema::drop('branding_revisions');
        DB::statement('DROP FUNCTION borututor_preserve_branding()');
        DB::statement('ALTER TABLE media DROP CONSTRAINT media_private_format, ADD CONSTRAINT media_private_format CHECK ('.self::MEDIA.')');
    }
};
