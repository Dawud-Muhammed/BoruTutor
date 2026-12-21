<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Individual agreements retain the selected request's learner and subject rows.
        DB::statement('CREATE TRIGGER preserve_request_rosters BEFORE TRUNCATE ON request_requirements
            FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER preserve_request_rosters ON request_requirements');
    }
};
