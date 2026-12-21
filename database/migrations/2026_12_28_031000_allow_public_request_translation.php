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
        OR (kind = 'tutor' AND field IN ('bio','headline')
            AND owner_id IS NULL AND language IS NULL
            AND public AND published AND allow_external)
        OR (kind = 'draft' AND field NOT IN ('name','email','phone')
            AND language IS NOT DISTINCT FROM 'en' AND owner_id IS NOT NULL
            AND NOT public AND NOT published AND NOT allow_external)
    SQL;

    public function up(): void
    {
        DB::statement('ALTER TABLE translation_sources DROP CONSTRAINT translation_source_kind,
            ADD CONSTRAINT translation_source_kind CHECK ('.self::EXISTING.<<<'SQL'
                OR (kind = 'work' AND field = 'brief'
                    AND owner_id IS NULL AND language IS NULL
                    AND public AND published AND allow_external)
            )
        SQL);
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION clear_work_translations() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                DELETE FROM translation_sources
                WHERE kind = 'work' AND reference LIKE OLD.public_id::text || ':%';
                RETURN NULL;
            END $$;
            CREATE TRIGGER work_translation_changed
            AFTER UPDATE OF revision, status OR DELETE ON tutoring_requests
            FOR EACH ROW EXECUTE FUNCTION clear_work_translations()
        SQL);
    }

    public function down(): void
    {
        if (DB::table('translation_sources')->where('kind', 'work')->exists()) {
            throw new LogicException('Preserve translated briefs before rollback.');
        }
        DB::statement('DROP TRIGGER work_translation_changed ON tutoring_requests');
        DB::statement('DROP FUNCTION clear_work_translations()');
        DB::statement('ALTER TABLE translation_sources DROP CONSTRAINT translation_source_kind,
            ADD CONSTRAINT translation_source_kind CHECK ('.self::EXISTING.')');
    }
};
