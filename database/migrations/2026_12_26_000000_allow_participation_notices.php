<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PREVIOUS = "(type IN ('photo.updated','photo.removed') OR type ~ '^(basic|tutor)[.](submitted|resubmitted|approved|rejected|invalidated|revoked)$')";

    public function up(): void
    {
        $this->allow(self::PREVIOUS.<<<'SQL'
            OR type ~ '^guardian[.](requested|accepted|declined|cancelled|revoked|expired)$'
            OR type ~ '^group[.](invited|accepted|declined|cancelled|expired|left|removed|archived)$'
            OR type = 'concern.reported'
            OR type ~ '^observation[.](requested|approved|declined|withdrawn|cancelled|superseded|host)$'
            SQL);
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
