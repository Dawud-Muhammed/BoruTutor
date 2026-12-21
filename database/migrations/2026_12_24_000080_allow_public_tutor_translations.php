<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const EXISTING = <<<'SQL'
        (kind IN ('demo', 'live_sample') AND field IN ('bio', 'request', 'description'))
        OR (kind = 'site' AND field IN ('description','about','help')
            AND language IS NOT DISTINCT FROM 'en' AND owner_id IS NOT NULL
            AND public AND published AND allow_external)
    SQL;

    public function up(): void
    {
        DB::statement('ALTER TABLE translation_sources DROP CONSTRAINT translation_source_kind,
            ADD CONSTRAINT translation_source_kind CHECK ('.self::EXISTING.<<<'SQL'
                OR (kind = 'tutor' AND field IN ('bio','headline')
                    AND owner_id IS NULL AND language IS NULL
                    AND public AND published AND allow_external)
            )
        SQL);
        // No old public prose or queued result survives an edit or withdrawal.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION borututor_clear_tutor_translations() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                DELETE FROM translation_sources
                WHERE kind = 'tutor' AND reference LIKE OLD.public_id::text || ':%';
                RETURN NULL;
            END $$;
            CREATE TRIGGER tutor_translation_changed
            AFTER UPDATE OF version, published, public_id, headline, biography, display_name OR DELETE ON member_profiles
            FOR EACH ROW EXECUTE FUNCTION borututor_clear_tutor_translations()
        SQL);
    }

    public function down(): void
    {
        if (DB::table('translation_sources')->where('kind', 'tutor')->exists()) {
            throw new LogicException('Preserve tutor translations before rolling back.');
        }
        DB::statement('DROP TRIGGER tutor_translation_changed ON member_profiles');
        DB::statement('DROP FUNCTION borututor_clear_tutor_translations()');
        DB::statement('ALTER TABLE translation_sources DROP CONSTRAINT translation_source_kind,
            ADD CONSTRAINT translation_source_kind CHECK ('.self::EXISTING.')');
    }
};
