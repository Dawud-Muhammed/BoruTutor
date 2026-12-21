<?php

declare(strict_types=1);

namespace App\Queries\Agreements;

use Illuminate\Support\Facades\DB;

/** These decisions belong to future funding and volunteer workflows, never to an editor. */
class AgreementEligibility
{
    public function voluntary(int $requestId): bool
    {
        // Only the guarded demonstration seeder can record a fictional approval.
        return app()->environment('testing') && DB::table('access_events')
            ->where('action', 'demo.voluntary')->where('target', 'marketplace')
            ->where('reference', (string) $requestId)->where('category', 'owner')->where('outcome', 'success')->exists();
    }

    public function funded(int $requestId): bool
    {
        // No funding orders exist yet. Replace this check under the hire lock before introducing them.
        return false;
    }
}
