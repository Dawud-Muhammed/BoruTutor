<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ReviewPermission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Only definitions change here. No new permission inherits a role or scope.
        $definitions = [];
        foreach (ReviewPermission::cases() as $permission) {
            $definitions[] = [
                'code' => $permission->value,
                'group_name' => $permission->group(),
                'sensitivity' => $permission === ReviewPermission::View ? 'standard' : 'high',
                'scope_types' => json_encode(['queue', 'record'], JSON_THROW_ON_ERROR),
                'available' => $permission->available(),
            ];
        }

        DB::table('permissions')->upsert($definitions, ['code'], ['group_name', 'sensitivity', 'scope_types', 'available']);
    }
}
