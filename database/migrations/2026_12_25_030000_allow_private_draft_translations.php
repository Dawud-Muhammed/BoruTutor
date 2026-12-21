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
    SQL;

    public function up(): void
    {
        DB::statement('ALTER TABLE translation_sources DROP CONSTRAINT translation_source_kind,
            ADD CONSTRAINT translation_source_kind CHECK ('.self::EXISTING.<<<'SQL'
                OR (kind = 'draft' AND field NOT IN ('name','email','phone')
                    AND language IS NOT DISTINCT FROM 'en' AND owner_id IS NOT NULL
                    AND NOT public AND NOT published AND NOT allow_external)
            )
        SQL);
        // The generic external/public translation path stays closed. Only the
        // private job with explicit consent can handle these encrypted entries.
        DB::statement(<<<'SQL'
            ALTER TABLE content_translations
                ADD COLUMN draft_slot varchar(64),
                ADD COLUMN source_version integer,
                ADD COLUMN target_version integer,
                ADD COLUMN target_fingerprint varchar(64),
                ADD CONSTRAINT translation_draft_binding CHECK (
                    (draft_slot IS NULL AND source_version IS NULL
                        AND target_version IS NULL AND target_fingerprint IS NULL)
                    OR (draft_slot IS NOT NULL AND length(draft_slot) = 64
                        AND source_version IS NOT NULL AND source_version > 0
                        AND target_version IS NOT NULL AND target_version > 0
                        AND target_fingerprint IS NOT NULL AND length(target_fingerprint) = 64
                        AND origin = 'ai' AND target <> 'en')
                )
        SQL);
        DB::statement('CREATE UNIQUE INDEX translation_draft_slot ON content_translations (draft_slot) WHERE draft_slot IS NOT NULL');
    }

    public function down(): void
    {
        if (DB::table('translation_sources')->where('kind', 'draft')->exists()
            || DB::table('content_translations')->whereNotNull('draft_slot')->exists()) {
            throw new LogicException('Preserve private draft suggestions before rolling back.');
        }

        DB::statement('ALTER TABLE content_translations DROP CONSTRAINT translation_draft_binding,
            DROP COLUMN draft_slot, DROP COLUMN source_version, DROP COLUMN target_version, DROP COLUMN target_fingerprint');
        DB::statement('ALTER TABLE translation_sources DROP CONSTRAINT translation_source_kind,
            ADD CONSTRAINT translation_source_kind CHECK ('.self::EXISTING.')');
    }
};
