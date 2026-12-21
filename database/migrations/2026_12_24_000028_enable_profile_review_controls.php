<?php

declare(strict_types=1);

use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        (new PermissionSeeder)->run();
        DB::statement(<<<'SQL'
            ALTER TABLE notifications DROP CONSTRAINT notifications_supported,
            ADD CONSTRAINT notifications_supported CHECK (
                (type IN ('photo.updated','photo.removed') OR
                 type ~ '^(basic|tutor)[.](submitted|resubmitted|approved|rejected|invalidated|revoked)$')
                AND data = '[]'::jsonb)
            SQL);
    }

    public function down(): void
    {
        $codes = ['profiles.review', 'tutor_evidence.view', 'verification.revoke'];
        if (DB::table('notifications')->whereNotIn('type', ['photo.updated', 'photo.removed'])->exists()
            || DB::table('role_permissions')->whereIn('permission_code', [...$codes, 'tutor_credentials.review'])->exists()) {
            throw new LogicException('Preserve verification grants and notices before rollback.');
        }
        DB::table('permissions')->whereIn('code', $codes)->delete();
        DB::table('permissions')->where('code', 'tutor_credentials.review')->update(['available' => false]);
        DB::statement("ALTER TABLE notifications DROP CONSTRAINT notifications_supported,
            ADD CONSTRAINT notifications_supported CHECK (type IN ('photo.updated','photo.removed') AND data = '[]'::jsonb)");
    }
};
