<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PREVIOUS = <<<'SQL'
        type IN ('photo.updated','photo.removed','concern.reported')
        OR type ~ '^(basic|tutor)[.](submitted|resubmitted|approved|rejected|invalidated|revoked)$'
        OR type ~ '^guardian[.](requested|accepted|declined|cancelled|revoked|expired)$'
        OR type ~ '^group[.](invited|accepted|declined|cancelled|expired|left|removed|archived)$'
        OR type ~ '^observation[.](requested|approved|declined|withdrawn|cancelled|superseded|host)$'
        OR type ~ '^request[.](published|revised|closed|withdrawn|invited|responded|cancelled|proposed|updated|countered|retracted|declined|hired)$'
        OR type ~ '^agreement[.](submitted|counter|replacement|declined|changes|accepted|finalized|shared|revoked|access)$'
        SQL;

    public function up(): void
    {
        $this->allow(self::PREVIOUS." OR type ~ '^booking[.](reserved|voluntary|expired|proposed|accepted|declined|withdrawn|conflict|cancelled|review|replaced)$'");
    }

    public function down(): void
    {
        $this->allow(self::PREVIOUS);
    }

    private function allow(string $types): void
    {
        DB::statement("ALTER TABLE notifications DROP CONSTRAINT notifications_supported,
            ADD CONSTRAINT notifications_supported CHECK (($types) AND data = '[]'::jsonb)");
    }
};
