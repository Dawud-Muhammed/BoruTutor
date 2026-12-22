<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Null retains the original shared range. No historical revision is rewritten.
        DB::statement(<<<'SQL'
            ALTER TABLE request_revisions ADD COLUMN availability jsonb,
                ADD CONSTRAINT request_availability_shape CHECK (
                    availability IS NULL OR (
                        (availability = '{"flexible":true,"times":[]}'::jsonb
                            AND days = '[1,2,3,4,5,6,7]'::jsonb AND starts = 0 AND ends = 1439)
                        OR (availability @> '{"flexible":false}'::jsonb
                            AND availability - ARRAY['flexible','times'] = '{}'::jsonb
                            AND jsonb_typeof(availability->'times') = 'array'
                            AND jsonb_array_length(availability->'times') = jsonb_array_length(days)
                            AND jsonb_path_query_array(availability, '$.times[*].day') = days)
                    ) IS TRUE
                )
        SQL);
    }

    public function down(): void
    {
        DB::statement('LOCK TABLE request_revisions IN ACCESS EXCLUSIVE MODE');
        if (DB::table('request_revisions')->whereNotNull('availability')->exists()) {
            throw new LogicException('Preserve flexible and individual availability before rollback.');
        }
        DB::statement('ALTER TABLE request_revisions DROP COLUMN availability');
    }
};
