<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Actions\Access\ManageGrants;
use App\Actions\Access\ManageRoles;
use App\Enums\AccountCategory;
use App\Models\User;
use App\Services\Access\Authority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ConcurrentRevocationTest extends TestCase
{
    use RefreshDatabase, SerializesOperations;

    protected array $connectionsToTransact = [];

    public function test_concurrent_owners_cannot_apply_the_same_grant_revocation_twice(): void
    {
        RefreshDatabaseState::$migrated = false;
        $owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $staff = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Staff]);
        $role = app(ManageRoles::class)->create($owner, 'Reader', 'Read assigned items', ['reviews.view'], 'team');
        $queue = DB::table('review_queues')->where('name', 'A')->value('id');
        $grant = app(ManageGrants::class)->assign($owner, $staff->id, 0, $role, $queue, null, 'coverage', 0);
        $revoke = static fn () => app(ManageGrants::class)->revoke($owner, $staff->id, 1, $grant, 'security');
        $this->assertConcurrentOutcome($revoke, static function () use ($revoke): string {
            try {
                $revoke();

                return 'repeated';
            } catch (ValidationException $error) {
                return array_key_first($error->errors());
            }
        }, 'version');
        self::assertFalse(app(Authority::class)->canReview($staff));
        self::assertSame(2, $staff->fresh()->access_version);
        self::assertSame(1, DB::table('access_events')->where('action', 'grant.revoked')->count());
        $this->assertDatabaseHas('access_events', ['action' => 'access.denied', 'actor_id' => $owner->id]);
    }
}
