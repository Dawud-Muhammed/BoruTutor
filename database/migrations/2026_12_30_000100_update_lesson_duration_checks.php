<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->replace(1, 1439);
    }

    public function down(): void
    {
        if (DB::table('request_revisions')->whereNotBetween('duration', [15, 240])->exists()
            || DB::table('proposal_offers')->whereNotBetween('minutes', [15, 240])->exists()) {
            throw new LogicException('Preserve shorter and longer lesson history before rollback.');
        }
        $this->replace(15, 240);
    }

    private function replace(int $min, int $max): void
    {
        DB::statement("ALTER TABLE request_revisions DROP CONSTRAINT request_revisions_check,
            ADD CONSTRAINT request_revisions_check CHECK (duration BETWEEN $min AND $max AND starts+duration<=ends)");
        DB::statement("ALTER TABLE proposal_offers DROP CONSTRAINT proposal_offers_minutes_check,
            ADD CONSTRAINT proposal_offers_minutes_check CHECK (minutes BETWEEN $min AND $max)");
    }
};
