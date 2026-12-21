<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE translation_sources DROP CONSTRAINT translation_source_kind,
            ADD CONSTRAINT translation_source_kind CHECK (
                (kind IN ('demo', 'live_sample') AND field IN ('bio', 'request', 'description'))
                OR (kind = 'site' AND field IN ('description','about','help')
                    AND language IS NOT DISTINCT FROM 'en' AND owner_id IS NOT NULL
                    AND public AND published AND allow_external)
            )
        SQL);
    }

    public function down(): void
    {
        if (DB::table('translation_sources')->where('kind', 'site')->exists()) {
            throw new LogicException('Preserve site translations before rolling back.');
        }
        DB::statement(<<<'SQL'
            ALTER TABLE translation_sources DROP CONSTRAINT translation_source_kind,
            ADD CONSTRAINT translation_source_kind CHECK (
                kind IN ('demo', 'live_sample') AND field IN ('bio', 'request', 'description')
            )
        SQL);
    }
};
