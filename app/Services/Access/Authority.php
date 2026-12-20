<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\AccountCategory;
use App\Enums\ReviewPermission;
use App\Models\ReviewRecord;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

final readonly class Authority
{
    public function __construct(private AccessAudit $audit) {}

    public function owner(User $actor): User
    {
        $current = User::query()->find($actor->id);
        if (! $this->isOwner($actor, $current)) {
            $this->audit->record($current, 'access.denied', 'access', outcome: 'denied');
            throw new AuthorizationException;
        }

        return $current;
    }

    private function isOwner(User $actor, ?User $current): bool
    {
        return $current?->category === AccountCategory::Owner && $current->privilegedReady()
            && $actor->category === AccountCategory::Owner && $actor->privilegedReady() && $actor->session_version === $current->session_version;
    }

    /**
     * @template T
     *
     * @param  Closure(User):T  $action
     * @return T
     */
    public function admin(User $actor, Closure $action): mixed
    {
        try {
            return DB::transaction(function () use ($actor, $action) {
                // Serialize administrative writes. Review workers share the same lock in read mode.
                DB::select("SELECT pg_advisory_xact_lock(hashtext('borututor.access'))");
                $current = User::query()->lockForUpdate()->find($actor->id);
                if (! $this->isOwner($actor, $current)) {
                    throw new AuthorizationException;
                }

                return $action($current);
            });
        } catch (Throwable $failure) {
            // This insert must survive rollback of the unsuccessful change.
            $denied = $failure instanceof AuthorizationException || $failure instanceof ValidationException;
            $this->audit->record($actor, $denied ? 'access.denied' : 'access.failed', 'access', outcome: $denied ? 'denied' : 'failed');
            throw $failure;
        }
    }

    /** @template T
     * @param  Closure():T  $action
     * @return T
     */
    public function reviewTransaction(Closure $action): mixed
    {
        return DB::transaction(static function () use ($action) {
            DB::select("SELECT pg_advisory_xact_lock_shared(hashtext('borututor.access'))");

            return $action();
        });
    }

    public function canReview(User $actor, string $permission = 'reviews.view'): bool
    {
        return $this->grants($actor, $permission)->exists();
    }

    /** The proposed assignee must have a grant even while the record is exclusive to someone else. */
    public function canReceiveAssignment(User $staff, ReviewRecord $record): bool
    {
        return $record->open && $record->consent && $staff->id !== $record->subject_id
            && $this->permissions($staff, ReviewPermission::View->value)
                ->where(fn (Query $query) => $query->where('staff_grants.queue_id', $record->queue_id)
                    ->orWhere('staff_grants.record_id', $record->id))->exists();
    }

    public function queues(User $actor, string $permission = 'reviews.view'): Query
    {
        return DB::table('review_queues')->whereIn('id', $this->grants($actor, $permission)
            ->select('staff_grants.queue_id')->whereNotNull('staff_grants.queue_id'));
    }

    public function grants(User $actor, string $permission = 'reviews.view'): Query
    {
        return $this->permissions($actor, $permission)->where(function (Query $query) use ($actor): void {
            $query->whereNull('staff_grants.record_id')
                ->orWhereIn('staff_grants.record_id', $this->eligible($actor)->select('review_records.id'));
        });
    }

    /** @return Builder<ReviewRecord> */
    public function reviews(User $actor, string $permission = 'reviews.view'): Builder
    {
        // Match permission and scope on the SAME grant, including for counts, searches and policies.
        $grants = $this->permissions($actor, $permission)->select('staff_grants.id')
            ->where(function (Query $grant): void {
                $grant->whereColumn('staff_grants.queue_id', 'review_records.queue_id')
                    ->orWhereColumn('staff_grants.record_id', 'review_records.id');
            });

        return $this->eligible($actor)->whereExists($grants);
    }

    public function record(User $actor, int $id, string $permission = 'reviews.view'): ReviewRecord
    {
        $record = $this->reviews($actor, $permission)->find($id);
        if (! $record) {
            $this->audit->record($actor, 'review.denied', 'review', $id, outcome: 'denied');
            throw new NotFoundHttpException;
        }

        return $record;
    }

    /** @return Builder<ReviewRecord> */
    private function eligible(User $actor): Builder
    {
        return ReviewRecord::query()
            ->where('review_records.open', true)->where('review_records.consent', true)
            ->whereRaw('review_records.subject_id IS DISTINCT FROM ?', [$actor->id])
            ->whereRaw('(review_records.assigned_to IS NULL OR review_records.assigned_to = ?)', [$actor->id]);
    }

    private function permissions(User $actor, string $permission): Query
    {
        $query = DB::table('staff_grants')
            ->select('staff_grants.*', 'roles.name as role_name')
            ->join('users', 'staff_grants.staff_id', '=', 'users.id')
            ->join('roles', 'roles.id', '=', 'staff_grants.role_id')
            ->join('role_permissions', 'roles.id', '=', 'role_permissions.role_id')
            ->join('permissions', 'permissions.code', '=', 'role_permissions.permission_code')
            ->where('staff_grants.staff_id', $actor->id)->whereNull('staff_grants.revoked_at')
            ->whereNull('roles.archived_at')->where('users.category', 'staff')
            ->where('users.session_version', $actor->session_version)
            ->whereNull('users.suspended_at')->whereNotNull('users.mobile_verified_at')->whereNotNull('users.mobile')
            ->whereNotNull('users.two_factor_confirmed_at')->whereRaw("btrim(users.two_factor_secret) <> ''")
            ->where('permissions.available', true)
            ->whereRaw("permissions.scope_types @> CASE WHEN staff_grants.queue_id IS NULL THEN '[\"record\"]'::jsonb ELSE '[\"queue\"]'::jsonb END");
        if ($actor->category !== AccountCategory::Staff || ! $actor->privilegedReady() || ! ReviewPermission::tryFrom($permission)?->available()) {
            return $query->whereRaw('FALSE');
        }

        if ($permission === ReviewPermission::Review->value) {
            $query->whereExists(DB::table('role_permissions as required')
                ->whereColumn('required.role_id', 'roles.id')->where('required.permission_code', ReviewPermission::View->value));
        }

        return $query->where('permissions.code', $permission);
    }
}
