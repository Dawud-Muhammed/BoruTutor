<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Actions\Access\ManageGrants;
use App\Actions\Access\ManageRoles;
use App\Actions\Access\ManageStaff;
use App\Actions\Access\QueueReview;
use App\Enums\AccountCategory;
use App\Models\ReviewRecord;
use App\Models\User;
use App\Queries\Access\AuditHistory;
use App\Queries\Access\StaffReviews;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use App\Services\Assistant\AssistantTools;
use Closure;
use Database\Seeders\PermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class ScopedAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $staff;

    private Authority $access;

    private ManageRoles $roles;

    private ManageGrants $grants;

    private int $a;

    private int $b;

    private int $first;

    private int $other;

    private const VIEW = ['reviews.view'];

    private const BOTH = ['reviews.view', 'reviews.review'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $this->staff = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Staff]);
        $this->access = app(Authority::class);
        $this->roles = app(ManageRoles::class);
        $this->grants = app(ManageGrants::class);
        $this->a = DB::table('review_queues')->where('name', 'A')->value('id');
        $this->b = DB::table('review_queues')->where('name', 'B')->value('id');
        $this->first = $this->record($this->a);
        $this->other = $this->record($this->b);
    }

    private function record(int $queue, array $attributes = []): int
    {
        return DB::table('review_records')->insertGetId($attributes + [
            'queue_id' => $queue, 'title' => 'Fictional evidence', 'consent' => true,
        ]);
    }

    private function role(string $name = 'Review team', array $codes = self::BOTH): int
    {
        return $this->roles->create($this->owner, $name, 'Review assigned evidence', $codes, 'team');
    }

    private function assign(int $role, ?int $queue, ?int $record = null, ?User $staff = null): int
    {
        $person = ($staff ?? $this->staff)->fresh();
        $version = DB::table('roles')->where('id', $role)->value('version') ?? 0;

        return $this->grants->assign($this->owner, $person->id, $person->access_version, $role, $queue, $record, 'coverage', $version);
    }

    private function denied(Closure $attempt, string $exception = ValidationException::class): void
    {
        try {
            $attempt();
            self::fail('Unexpectedly authorized');
        } catch (ValidationException|AuthorizationException|NotFoundHttpException|QueryException $error) {
            self::assertInstanceOf($exception, $error);
        }
    }

    private function runJob(): void
    {
        $job = Queue::connection('database')->pop();
        self::assertNotNull($job);
        $job->fire();
        $job->delete();
    }

    public function test_t03_revoke_from_open_page_during_encrypted_queued_review_and_refresh_assistant_navigation(): void
    {
        $grant = $this->assign($this->role(), $this->a);
        $opened = $this->staff->fresh();
        $record = $this->access->record($opened, $this->first);
        self::assertTrue($opened->can('review', $record));
        self::assertSame([$this->a], $this->access->queues($opened)->pluck('id')->all());
        $this->denied(fn () => $this->access->record($opened, $this->other), NotFoundHttpException::class);
        $links = fn () => array_column((new AssistantTools($this->staff->fresh(), 'en'))->execute('navigation', '{}')['links'], 'url');
        self::assertContains('/staff/reviews', $links());
        $queue = app(QueueReview::class);
        $queue->execute($opened, $record->id);
        $this->assertDatabaseCount('jobs', 1);
        self::assertStringNotContainsString($record->title, DB::table('jobs')->value('payload'));

        $this->grants->revoke($this->owner, $opened->id, $opened->access_version, $grant, 'security');
        self::assertGreaterThan($opened->access_version, $opened->fresh()->access_version);
        self::assertFalse($opened->can('view', $record));
        $this->denied(fn () => $queue->execute($opened, $record->id), NotFoundHttpException::class);
        $this->runJob();
        self::assertNull($record->fresh()->checked_at);
        self::assertNotContains('/staff/reviews', $links());
        $this->assertDatabaseHas('access_events', ['actor_id' => $this->owner->id, 'action' => 'grant.revoked', 'reference' => (string) $opened->id]);
        foreach (['review.denied', 'review.skipped'] as $action) {
            $this->assertDatabaseHas('access_events', ['actor_id' => $opened->id, 'action' => $action, 'reference' => (string) $record->id, 'outcome' => 'denied']);
        }
        self::assertSame(1, DB::table('access_events')->whereIn('action', ['review.queued', 'review.skipped'])->distinct()->count('request_id'));
    }

    public function test_permission_never_multiplies_into_another_queue_or_another_record(): void
    {
        $view = $this->role('Treasurer', self::VIEW);
        $review = $this->role('Operations');
        $this->assign($view, $this->a);
        $this->assign($review, $this->b);
        $third = $this->record($this->a);
        self::assertSame([$this->other], $this->access->reviews($this->staff, 'reviews.review')->pluck('id')->all());
        self::assertFalse($this->staff->can('review', ReviewRecord::findOrFail($this->first)));
        $specific = $this->assign($review, null, $this->first);
        self::assertEqualsCanonicalizing([$this->first, $this->other], $this->access->reviews($this->staff, 'reviews.review')->pluck('id')->all());
        self::assertFalse($this->staff->can('review', ReviewRecord::findOrFail($third)));
        self::assertSame(3, $this->access->reviews($this->staff)->count());
        $this->grants->revoke($this->owner, $this->staff->id, $this->staff->fresh()->access_version, $specific, 'team');
        self::assertTrue($this->staff->can('view', ReviewRecord::findOrFail($this->first)));
        self::assertSame([$this->other], $this->access->reviews($this->staff, 'reviews.review')->pluck('id')->all());
    }

    public function test_assignment_eligibility_search_totals_and_no_conflict_or_consent_override(): void
    {
        $this->assign($this->role(), $this->a);
        $restricted = [
            $this->record($this->a, ['subject_id' => $this->staff->id]),
            $this->record($this->a, ['open' => false]),
            $this->record($this->a, ['consent' => false]),
            $this->other,
        ];
        foreach ($restricted as $id) {
            self::assertFalse($this->staff->can('view', ReviewRecord::findOrFail($id)));
        }
        $this->record($this->b, ['title' => 'Unrelated']);
        $listing = app(StaffReviews::class);
        $result = $listing->listing($this->staff, 'Fictional');
        self::assertSame(1, $result['records']['total']);
        self::assertSame(1, $result['queues']->first()['count']);
        self::assertSame(0, $listing->listing($this->staff, 'Unrelated')['records']['total']);
        self::assertSame(0, $listing->listing($this->staff, '%')['records']['total']);
        self::assertFalse($this->owner->can('view', ReviewRecord::findOrFail($this->first)));
        self::assertFalse($this->access->canReview($this->staff, 'financial.complete'));
        self::assertFalse($this->access->canReview($this->staff, 'disputes.review'));
        self::assertFalse($this->access->canReview($this->staff, ''));
    }

    public function test_reassignment_requires_existing_scope_and_displaces_previous_reviewers_and_pending_checks(): void
    {
        $other = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Staff]);
        $role = $this->role();
        $this->assign($role, $this->a);
        $assign = fn (int $version, ?int $staff) => $this->grants->reassign($this->owner, $this->first, $version, $staff, 'coverage');
        $this->denied(fn () => $assign(0, $other->id));
        $this->assign($role, null, $this->first, $other);
        $assign(0, $this->staff->id);
        self::assertSame(0, $this->access->reviews($other)->count());
        app(QueueReview::class)->execute($this->staff->fresh(), $this->first);
        $this->denied(fn () => $assign(0, $other->id));
        $assign(1, $other->id);
        self::assertSame(0, $this->access->reviews($this->staff)->count());
        self::assertTrue($other->can('review', ReviewRecord::findOrFail($this->first)));
        $this->runJob();
        $this->assertDatabaseHas('access_events', ['action' => 'review.skipped', 'outcome' => 'denied']);
        $assign(2, null);
        self::assertTrue($this->staff->can('review', ReviewRecord::findOrFail($this->first)));
    }

    public function test_worker_rechecks_consent_and_applies_only_one_check_per_record_revision(): void
    {
        $this->assign($this->role(), $this->a);
        $queue = app(QueueReview::class);
        $queue->execute($this->staff->fresh(), $this->first);
        DB::table('review_records')->where('id', $this->first)->update(['consent' => false]);
        $this->runJob();
        self::assertNull(ReviewRecord::findOrFail($this->first)->checked_at);
        DB::table('review_records')->where('id', $this->first)->update(['consent' => true]);
        $queue->execute($this->staff->fresh(), $this->first);
        $queue->execute($this->staff->fresh(), $this->first);
        $this->runJob();
        $this->runJob();
        self::assertSame(1, DB::table('access_events')->where('action', 'review.checked')->count());
        self::assertNotNull(ReviewRecord::findOrFail($this->first)->checked_at);
    }

    public function test_role_edits_invalidate_impact_previews_and_archive_cannot_silently_restore_grants(): void
    {
        $role = $this->role();
        $this->assign($role, $this->a);
        $edit = fn (int $version, array $codes) => $this->roles->update($this->owner, $role, $version, 'Updated', 'New scope', $codes, 'team');
        $this->denied(fn () => $edit(0, self::VIEW));
        $edit(1, self::VIEW);
        self::assertTrue($this->access->canReview($this->staff));
        self::assertFalse($this->access->canReview($this->staff, 'reviews.review'));
        $edit(2, []);
        self::assertFalse($this->access->canReview($this->staff));
        $this->denied(fn () => $this->assign($role, $this->b));
        $edit(3, self::BOTH);
        $this->roles->archive($this->owner, $role, 4, true, 'correction');
        $this->assertDatabaseHas('access_events', ['action' => 'grant.revoked', 'reference' => (string) $this->staff->id, 'reason' => 'correction']);
        self::assertFalse($this->access->canReview($this->staff));
        $this->denied(fn () => $this->assign($role, $this->b));
        $this->denied(fn () => $edit(5, self::VIEW));
        $this->roles->archive($this->owner, $role, 5, false, 'team');
        self::assertFalse($this->access->canReview($this->staff));
        $this->assign($role, $this->a);
        self::assertTrue($this->access->canReview($this->staff));
        $this->assertDatabaseCount('staff_grants', 2);
    }

    public function test_access_commands_reject_self_assignment_unknown_or_reserved_permissions_and_invalid_scopes(): void
    {
        $role = $this->role();
        $this->denied(fn () => $this->role('  REVIEW TEAM '));
        foreach ([[], ['financial.complete'], ['reviews.review'], ['reviews.view', 'reviews.view'], ['disputes.review'], ['*']] as $invalid) {
            $this->denied(fn () => $this->role('Forbidden', $invalid));
        }
        foreach ([[null, null], [0, null], [null, -1], [$this->a, $this->first]] as [$queue, $record]) {
            $this->denied(fn () => $this->assign($role, $queue, $record));
        }
        $this->denied(fn () => $this->assign(-1, $this->a));
        $this->denied(fn () => $this->assign($role, $this->a, null, $this->owner));
        $this->denied(fn () => $this->grants->assign($this->staff, $this->staff->id, 0, $role, $this->a, null, 'team', 0), AuthorizationException::class);
        $this->denied(fn () => $this->roles->create($this->staff, 'Admin', 'Admin', self::BOTH, 'other'), AuthorizationException::class);
        $this->assertDatabaseCount('staff_grants', 0);
        $this->assertDatabaseCount('roles', 1);
        $this->assertDatabaseHas('access_events', ['actor_id' => $this->staff->id, 'action' => 'access.denied', 'outcome' => 'denied']);
    }

    public function test_seed_sync_preserves_effective_grants_without_conferring_other_permissions(): void
    {
        $role = $this->role('Reader', self::VIEW);
        $grant = $this->assign($role, null, $this->first);
        $this->denied(fn () => $this->assign($role, null, $this->first));
        $this->seed(PermissionSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->assertDatabaseCount('permissions', 4);
        $this->assertDatabaseCount('role_permissions', 1);
        $this->assertDatabaseCount('staff_grants', 1);
        self::assertSame([$grant], $this->access->grants($this->staff)->pluck('staff_grants.id')->all());
        self::assertFalse($this->access->canReview($this->staff, 'reviews.review'));
        self::assertSame(0, $this->access->queues($this->staff)->count());
        self::assertSame([$this->first], $this->access->reviews($this->staff)->pluck('id')->all());
    }

    public function test_pending_grants_remain_dormant_and_cancellation_revokes_each_scope_once(): void
    {
        $pending = User::factory()->unverified()->create(['category' => AccountCategory::Staff, 'email' => null]);
        $role = $this->role();
        $this->assign($role, $this->a, null, $pending);
        $this->assign($role, null, $this->other, $pending);
        self::assertFalse($this->access->canReview($pending->fresh()));

        app(ManageStaff::class)->change($this->owner, $pending->id, $pending->fresh()->access_version, 'cancel', 'security');
        self::assertSame('cancelled', $pending->fresh()->staffStatus());
        self::assertSame(0, DB::table('staff_grants')->whereNull('revoked_at')->count());
        self::assertSame(2, DB::table('access_events')->where('action', 'grant.revoked')->where('reference', (string) $pending->id)->count());
        $this->denied(fn () => $this->assign($role, $this->b, null, $pending));
    }

    public function test_suspension_or_session_and_factor_loss_stop_stale_authority(): void
    {
        $this->assign($this->role(), $this->a);
        foreach (['suspended_at' => now(), 'session_version' => 1, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'mobile_verified_at' => null] as $field => $value) {
            $current = DB::table('users')->where('id', $this->staff->id);
            $old = $current->value($field);
            $current->update([$field => $value]);
            self::assertFalse($this->access->canReview($this->staff), $field);
            $current->update([$field => $old]);
        }
        DB::table('users')->where('id', $this->owner->id)->increment('session_version');
        $this->denied(fn () => $this->role('Obsolete'), AuthorizationException::class);
    }

    public function test_database_rejects_duplicate_and_malformed_grants_and_reserved_or_duplicate_permissions(): void
    {
        $role = $this->role();
        $this->assign($role, $this->a);
        $valid = ['staff_id' => $this->staff->id, 'role_id' => $role, 'queue_id' => $this->a];
        foreach ([[], ['queue_id' => null], ['record_id' => $this->first], ['staff_id' => $this->owner->id], ['category' => 'owner']] as $invalid) {
            $this->denied(fn () => DB::transaction(fn () => DB::table('staff_grants')->insert($invalid + $valid)), QueryException::class);
        }
        foreach (['reviews.view', 'tutor_credentials.review', 'financial.complete'] as $code) {
            $this->denied(fn () => DB::transaction(fn () => DB::table('role_permissions')->insert([
                'role_id' => $role, 'permission_code' => $code,
            ])), QueryException::class);
        }
        $this->assertDatabaseCount('staff_grants', 1);
    }

    public function test_audit_retains_denied_attempts_redacts_sensitive_fields_and_cannot_be_rewritten(): void
    {
        $secret = 'example-confidential-material';
        $data = ['password' => $secret, 'otp' => $secret, 'reference' => $secret, 'abilities' => [$secret], 'queue_id' => $secret];
        app(AccessAudit::class)->record($this->owner, 'access.denied', 'staff', $secret, $data, $data, $secret, 'denied');
        self::assertStringNotContainsString($secret, json_encode(DB::table('access_events')->sole(), JSON_THROW_ON_ERROR));
        $this->denied(fn () => app(AuditHistory::class)->listing($this->staff, '', ''), AuthorizationException::class);
        $this->denied(fn () => DB::transaction(fn () => DB::table('access_events')->update(['outcome' => 'success'])), QueryException::class);
        $this->denied(fn () => DB::transaction(fn () => DB::table('access_events')->delete()), QueryException::class);
        $this->assertDatabaseCount('access_events', 2);
    }
}
