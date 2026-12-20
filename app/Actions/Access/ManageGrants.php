<?php

declare(strict_types=1);

namespace App\Actions\Access;

use App\Enums\AccountCategory;
use App\Enums\ReviewPermission;
use App\Models\ReviewRecord;
use App\Models\User;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use App\Support\Localization\FieldMessages;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class ManageGrants
{
    public function __construct(private Authority $access, private AccessAudit $audit) {}

    public function assign(User $actor, int $staffId, int $version, int $roleId, ?int $queueId, ?int $recordId, string $reason, int $roleVersion): int
    {
        return $this->access->admin($actor, function (User $owner) use ($staffId, $version, $roleId, $queueId, $recordId, $reason, $roleVersion): int {
            $staff = $this->staff($staffId, $version);
            $role = DB::table('roles')->whereNull('archived_at')->where('id', $roleId)->lockForUpdate()->first();
            if (! $role || $role->version !== $roleVersion || in_array($staff->staffStatus(), ['suspended', 'cancelled'], true)) {
                throw FieldMessages::failure('role_id', 'governance.stale');
            }
            $this->scope($staffId, $queueId, $recordId);
            $codes = DB::table('role_permissions')->where('role_id', $roleId)->pluck('permission_code')->all();
            if (! in_array(ReviewPermission::View->value, $codes, true)) {
                throw FieldMessages::failure('role_id', 'governance.invalidScope');
            }
            $selection = ['staff_id' => $staffId, 'role_id' => $roleId, 'queue_id' => $queueId, 'record_id' => $recordId];
            if (DB::table('staff_grants')->where($selection)->whereNull('revoked_at')->exists()) {
                throw FieldMessages::failure('role_id', 'governance.duplicate');
            }
            $id = DB::table('staff_grants')->insertGetId($selection + ['created_at' => now()]);
            DB::table('users')->where('id', $staffId)->increment('access_version');
            DB::table('roles')->where('id', $roleId)->increment('version', 1, ['updated_at' => now()]);
            $this->audit->record($owner, 'grant.assigned', 'staff', $staffId, [],
                $selection + ['grant_id' => $id, 'abilities' => $codes], $reason);

            return $id;
        });
    }

    public function revoke(User $actor, int $staffId, int $version, int $grantId, string $reason): void
    {
        $this->access->admin($actor, function (User $owner) use ($staffId, $version, $grantId, $reason): void {
            $this->staff($staffId, $version);
            $grants = DB::table('staff_grants')->where('staff_id', $staffId)->whereNull('revoked_at')->where('id', $grantId);
            if (! $grants->exists()) {
                throw FieldMessages::failure('version', 'governance.stale');
            }
            $this->remove($owner, $grants, $staffId, $reason);
        });
    }

    public function cancel(User $actor, int $staffId, string $reason): void
    {
        $this->access->admin($actor, function (User $owner) use ($staffId, $reason): void {
            $staff = User::query()->where('category', AccountCategory::Staff)->lockForUpdate()->find($staffId);
            if ($staff?->staffStatus() !== 'cancelled') {
                throw FieldMessages::failure('version', 'governance.stale');
            }
            $grants = DB::table('staff_grants')->where('staff_id', $staffId)->whereNull('revoked_at');
            $this->remove($owner, $grants, $staffId, $reason);
        });
    }

    public function reassign(User $actor, int $recordId, int $version, ?int $staffId, string $reason): void
    {
        $this->access->admin($actor, function (User $owner) use ($recordId, $version, $staffId, $reason): void {
            $record = ReviewRecord::query()->lockForUpdate()->find($recordId);
            if (! $record || ! $record->open || ! $record->consent || $record->version !== $version || $record->assigned_to === $staffId) {
                throw FieldMessages::failure('version', 'governance.stale');
            }

            // An exclusive assignment can only narrow a scope that already grants access.
            if ($staffId !== null) {
                $staff = User::query()->where('category', AccountCategory::Staff)->lockForUpdate()->find($staffId);
                if (! $staff || ! $this->access->canReceiveAssignment($staff, $record)) {
                    throw FieldMessages::failure('staff_id', 'governance.invalidScope');
                }
            }
            $affected = DB::table('staff_grants')->whereNull('revoked_at')->select('staff_id')
                ->where(fn (Builder $query) => $query->where('queue_id', $record->queue_id)->orWhere('record_id', $recordId));
            DB::table('users')->whereIn('id', $affected)->increment('access_version');
            $before = ['staff_id' => $record->assigned_to, 'queue_id' => $record->queue_id, 'version' => $version];
            $record->assigned_to = $staffId;
            $record->version++;
            $record->save();
            $this->audit->record($owner, 'review.assigned', 'review', $recordId, $before,
                ['staff_id' => $staffId, 'queue_id' => $record->queue_id, 'version' => $record->version], $reason);
        });
    }

    private function staff(int $id, int $version): User
    {
        $staff = User::query()->where('category', AccountCategory::Staff)->lockForUpdate()->find($id);
        if (! $staff || $staff->access_version !== $version) {
            throw FieldMessages::failure('version', 'governance.stale');
        }

        return $staff;
    }

    private function scope(int $staffId, ?int $queueId, ?int $recordId): void
    {
        if (($queueId === null) === ($recordId === null)) {
            throw FieldMessages::failure('queue_id', 'governance.invalidScope');
        }
        if ($queueId !== null && ! DB::table('review_queues')->where('id', $queueId)->exists()) {
            throw FieldMessages::failure('queue_id', 'governance.invalidScope');
        }
        if ($recordId !== null) {
            $record = ReviewRecord::query()->lockForUpdate()->find($recordId);
            if (! $record || ! $record->open || ! $record->consent || $record->subject_id === $staffId
                || ($record->assigned_to !== null && $record->assigned_to !== $staffId)) {
                throw FieldMessages::failure('record_id', 'governance.invalidScope');
            }
        }
    }

    private function remove(User $owner, Builder $grants, int $staffId, string $reason): void
    {
        // Assignment changes invalidate pending impact previews for every affected role.
        $this->audit->revocations($owner, $grants, $reason);
        DB::table('roles')->whereIn('id', (clone $grants)->select('role_id'))->increment('version', 1, ['updated_at' => now()]);
        if ($grants->update(['revoked_at' => now()])) {
            DB::table('users')->where('id', $staffId)->increment('access_version');
        }
    }
}
