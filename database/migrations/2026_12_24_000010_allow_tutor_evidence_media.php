<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PHOTO = <<<'SQL'
        purpose = 'profile_photo' AND visibility = 'private'
        AND disk = 'private-media' AND mime_type = 'image/jpeg'
        AND storage_key ~ '^photos/[a-f0-9]{48}[.]jpg$'
        AND width = 256 AND height = 256 AND byte_size BETWEEN 1 AND 262144
        AND sha256 ~ '^[a-f0-9]{64}$'
        SQL;

    public function up(): void
    {
        // Evidence is a flattened, encrypted JPEG. Metadata describes the stored ciphertext.
        $photo = self::PHOTO;
        DB::statement(<<<SQL
            ALTER TABLE media DROP CONSTRAINT media_photo_format,
            ADD CONSTRAINT media_private_format CHECK (($photo) OR (
                purpose = 'tutor_evidence' AND visibility = 'private'
                AND disk = 'private-media' AND mime_type = 'image/jpeg'
                AND storage_key ~ '^evidence/[a-f0-9]{48}[.]enc$'
                AND width BETWEEN 1 AND 8192 AND height BETWEEN 1 AND 8192
                AND width::bigint * height <= 12000000 AND byte_size BETWEEN 1 AND 16777216
                AND sha256 ~ '^[a-f0-9]{64}$'
            ))
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION borututor_protect_tutor_evidence() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF OLD.retain_until > CURRENT_TIMESTAMP THEN
                        RAISE EXCEPTION 'Evidence is retained';
                    END IF;
                    RETURN OLD;
                END IF;
                IF (NEW.public_id, NEW.purpose, NEW.storage_key, NEW.sha256, NEW.byte_size, NEW.width, NEW.height)
                    IS DISTINCT FROM (OLD.public_id, OLD.purpose, OLD.storage_key, OLD.sha256, OLD.byte_size, OLD.width, OLD.height)
                    OR (NEW.owner_id IS NOT NULL AND OLD.owner_id IS DISTINCT FROM NEW.owner_id)
                    OR (OLD.retain_until > CURRENT_TIMESTAMP AND (NEW.retain_until IS NULL OR NEW.retain_until < OLD.retain_until))
                    OR (OLD.status IN ('failed','retired') AND NEW.status <> OLD.status)
                    OR (OLD.status = 'active' AND NEW.status NOT IN ('active','retired')) THEN
                    RAISE EXCEPTION 'Create a new evidence revision instead';
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER protect_tutor_evidence_revision BEFORE UPDATE OR DELETE ON media
            FOR EACH ROW WHEN (OLD.purpose = 'tutor_evidence') EXECUTE FUNCTION borututor_protect_tutor_evidence();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('media')->where('purpose', 'tutor_evidence')->exists()) {
            throw new LogicException('Cannot discard private evidence.');
        }
        DB::statement('DROP TRIGGER protect_tutor_evidence_revision ON media');
        DB::statement('DROP FUNCTION borututor_protect_tutor_evidence()');
        DB::statement('ALTER TABLE media DROP CONSTRAINT media_private_format, ADD CONSTRAINT media_photo_format CHECK ('.self::PHOTO.')');
    }
};
