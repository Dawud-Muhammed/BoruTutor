<?php

declare(strict_types=1);

namespace App\Actions\Access;

use App\Enums\ReviewPermission;
use App\Models\User;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\DB;

final readonly class ManageRoles
{
    public function __construct(private Authority $access, private AccessAudit $audit) {}

    /** @param array<array-key,mixed> $abilities */
    public function create(User $actor, string $name, string $description, array $abilities, string $reason): int
    {
        return $this->access->admin($actor, function (User $owner) use ($name, $description, $abilities, $reason): int {
            $abilities = $this->validate($name, $description, $abilities);
            $id = DB::table('roles')->insertGetId([
                'name' => trim($name), 'description' => trim($description), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->sync($id, [], $abilities);
            $this->audit->record($owner, 'role.created', 'role', $id, [], ['abilities' => $abilities, 'version' => 0], $reason);

            return $id;
        });
    }

    /** @param array<array-key,mixed> $abilities */
    public function update(User $actor, int $id, int $version, string $name, string $description, array $abilities, string $reason): void
    {
        $this->access->admin($actor, function (User $owner) use ($id, $version, $name, $description, $abilities, $reason): void {
            $this->role($id, $version, false);
            $abilities = $this->validate($name, $description, $abilities, $id);
            $old = array_values(DB::table('role_permissions')->where('role_id', $id)->pluck('permission_code')->all());
            $this->sync($id, $old, $abilities);
            DB::table('roles')->where('id', $id)->update([
                'name' => trim($name), 'description' => trim($description), 'version' => $version + 1, 'updated_at' => now(),
            ]);
            $this->invalidate($id);
            $this->audit->record($owner, 'role.updated', 'role', $id,
                ['abilities' => $old, 'version' => $version],
                ['abilities' => $abilities, 'version' => $version + 1], $reason);
        });
    }

    public function archive(User $actor, int $id, int $version, bool $archive, string $reason): void
    {
        $this->access->admin($actor, function (User $owner) use ($id, $version, $archive, $reason): void {
            $this->role($id, $version, ! $archive);
            DB::table('roles')->where('id', $id)->update([
                'version' => $version + 1, 'archived_at' => $archive ? now() : null, 'updated_at' => now(),
            ]);
            if ($archive) {
                $this->invalidate($id);
                $grants = DB::table('staff_grants')->where('role_id', $id)->whereNull('revoked_at');
                $this->audit->revocations($owner, $grants, $reason);
                $grants->update(['revoked_at' => now()]);
            }
            $this->audit->record($owner, $archive ? 'role.archived' : 'role.restored', 'role', $id,
                ['archived' => ! $archive, 'version' => $version],
                ['archived' => $archive, 'version' => $version + 1], $reason);
        });
    }

    private function role(int $id, int $version, bool $archived): void
    {
        $role = DB::table('roles')->where('id', $id)->lockForUpdate()->first();
        if (! $role || $role->version !== $version || ($role->archived_at !== null) !== $archived) {
            throw FieldMessages::failure('version', 'governance.stale');
        }
    }

    /**
     * @param  array<array-key,mixed>  $abilities
     * @return list<string>
     */
    private function validate(string $name, string $description, array $abilities, ?int $id = null): array
    {
        foreach (['name' => 80, 'description' => 500] as $field => $limit) {
            $text = $field === 'name' ? $name : $description;
            if (trim($text) === '' || mb_strlen($text) > $limit || str_contains($text, "\0")) {
                throw FieldMessages::failure($field, 'governance.invalidField');
            }
        }
        if (DB::table('roles')->whereRaw('lower(btrim(name)) = lower(?)', [trim($name)])
            ->when($id, fn ($query) => $query->where('id', '!=', $id))->exists()) {
            throw FieldMessages::failure('name', 'governance.nameTaken');
        }

        $codes = [];
        foreach ($abilities as $ability) {
            if (! is_string($ability) || ! ReviewPermission::tryFrom($ability)?->available()) {
                throw FieldMessages::failure('abilities', 'governance.invalidScope');
            }
            $codes[] = $ability;
        }
        if (($id === null && ! $abilities) || ! array_is_list($abilities)
            || DB::table('permissions')->where('available', true)->whereIn('code', $abilities)->count() !== count($abilities)) {
            throw FieldMessages::failure('abilities', 'governance.invalidScope');
        }
        if (in_array(ReviewPermission::Review->value, $abilities, true) && ! in_array(ReviewPermission::View->value, $abilities, true)) {
            throw FieldMessages::failure('abilities', 'governance.needsView');
        }

        return $codes;
    }

    /**
     * @param  list<string>  $old
     * @param  list<string>  $next
     */
    private function sync(int $id, array $old, array $next): void
    {
        if ($removed = array_diff($old, $next)) {
            DB::table('role_permissions')->where('role_id', $id)->whereIn('permission_code', $removed)->delete();
        }
        if ($added = array_diff($next, $old)) {
            DB::table('role_permissions')->insert(array_map(
                static fn (string $ability) => ['role_id' => $id, 'permission_code' => $ability],
                $added,
            ));
        }
    }

    private function invalidate(int $id): void
    {
        $affected = DB::table('staff_grants')->select('staff_id')->where('role_id', $id)->whereNull('revoked_at');
        DB::table('users')->whereIn('id', $affected)->increment('access_version');
    }
}
