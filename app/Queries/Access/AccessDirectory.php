<?php

declare(strict_types=1);

namespace App\Queries\Access;

use App\Enums\AccountCategory;
use App\Enums\ReviewPermission;
use App\Models\User;
use App\Services\Access\Authority;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class AccessDirectory
{
    public function __construct(private Authority $authority) {}

    public static function label(string $code): string
    {
        return 'ability'.ReviewPermission::from($code)->name;
    }

    /** @return array<int,array<string,mixed>> */
    public function permissions(User $actor): array
    {
        $this->authority->owner($actor);
        $uses = DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_id')->whereNull('archived_at')
            ->orderBy('name')->get(['permission_code', 'roles.id', 'name'])->groupBy('permission_code');

        return DB::table('permissions')->whereIn('code', array_column(ReviewPermission::cases(), 'value'))->orderByDesc('available')->orderByDesc('code')
            ->get()->map(static function (stdClass $p) use ($uses): array {
                $label = self::label($p->code);

                return [
                    'code' => $p->code, 'name' => $label, 'description' => $label.'Hint',
                    'group' => $p->group_name, 'sensitivity' => $p->sensitivity,
                    'scopes' => json_decode($p->scope_types, true, flags: JSON_THROW_ON_ERROR),
                    'available' => $p->available && ReviewPermission::from($p->code)->available(),
                    'roles' => $uses->get($p->code, collect())->map(static fn ($role) => ['id' => $role->id, 'name' => $role->name])->values(),
                ];
            })->values()->all();
    }

    private function roleQuery(User $actor, bool $impact = true): Builder
    {
        $this->authority->owner($actor);
        $roles = DB::table('roles')->orderBy('name')->orderBy('id')->select('roles.*')
            ->selectRaw('(SELECT json_agg(permission_code ORDER BY permission_code) FROM role_permissions WHERE role_id=roles.id) AS abilities');
        if ($impact) {
            $roles->selectRaw("(SELECT json_agg(json_build_object('id',u.id,'name',u.name) ORDER BY u.id)
                FROM users u WHERE u.id IN (SELECT staff_id FROM staff_grants WHERE role_id=roles.id AND revoked_at IS NULL)) AS assigned");
        }

        return $roles;
    }

    /** @return array<string,mixed> */
    private static function role(stdClass $role): array
    {
        return ['id' => $role->id, 'name' => $role->name, 'description' => $role->description, 'archived' => $role->archived_at !== null, 'version' => $role->version,
            'abilities' => json_decode($role->abilities ?? '[]', true, flags: JSON_THROW_ON_ERROR), 'assigned' => json_decode($role->assigned ?? '[]', true, flags: JSON_THROW_ON_ERROR)];
    }

    /** @return array<string,mixed> */
    public function roles(User $actor, string $term): array
    {
        return Pages::present($this->roleQuery($actor)->where('name', 'ilike', Pages::search($term))->paginate(12), self::role(...));
    }

    /** @return array<string,mixed> */
    public function detail(User $actor, int $id): array
    {
        return self::role($this->roleQuery($actor)->where('id', $id)->firstOrFail());
    }

    /** @return array<string,mixed> */
    public function options(User $actor): array
    {
        return [
            'roles' => $this->roleQuery($actor, false)->whereNull('archived_at')->get()->map(self::role(...)),
            'permissions' => $this->permissions($actor),
            'queues' => DB::table('review_queues')->orderBy('name')->get(['id', 'name']),
            'records' => DB::table('review_records')->where('open', true)->where('consent', true)
                ->orderBy('id')->select('id')->selectRaw("concat('#',id) as name")->get(),
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function grants(User $actor, ?int $staff = null): array
    {
        $effective = null;
        $base = DB::table('staff_grants as g')->whereNull('g.revoked_at');
        if ($actor->isPrivileged() && $actor->category === AccountCategory::Staff) {
            $base->whereIn('g.id', $this->authority->grants($actor)->select('staff_grants.id'));
        } else {
            $this->authority->owner($actor);
            if ($staff !== null) {
                $base->where('g.staff_id', $staff);
                $subject = User::where('category', 'staff')->findOrFail($staff);
                $effective = $this->authority->grants($subject)->pluck('staff_grants.id')->flip();
            }
        }

        return $base->join('roles as r', 'r.id', '=', 'g.role_id')->whereNull('r.archived_at')
            ->join('users as u', 'u.id', '=', 'g.staff_id')->leftJoin('review_queues as q', 'q.id', '=', 'g.queue_id')
            ->select(['g.id', 'g.queue_id', 'g.record_id', 'g.staff_id', 'u.name as staff', 'r.name as role', 'g.role_id', 'q.name as queue'])
            ->selectRaw('(SELECT json_agg(permission_code ORDER BY permission_code) FROM role_permissions WHERE role_id=g.role_id) AS abilities')
            ->orderByDesc('g.id')->get()->map(static function ($g) use ($effective): array {
                $labels = array_map(self::label(...), json_decode($g->abilities ?? '[]', true, flags: JSON_THROW_ON_ERROR));

                return [
                    'id' => $g->id, 'staff' => ['id' => $g->staff_id, 'name' => $g->staff], 'role' => ['id' => $g->role_id, 'name' => $g->role],
                    'queue' => $g->queue_id ? ['id' => $g->queue_id, 'name' => $g->queue] : null,
                    'record' => $g->record_id ? ['id' => $g->record_id, 'name' => '#'.$g->record_id] : null,
                    'abilities' => $labels, 'effective' => $effective === null || $effective->has($g->id) ? $labels : [],
                ];
            })->values()->all();
    }
}
