<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Actions\Access\BootstrapPlatformOwner;
use App\Contracts\SmsSender;
use App\Enums\AccountCategory;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ConcurrentBootstrapTest extends TestCase
{
    use RefreshDatabase, SerializesOperations;

    protected array $connectionsToTransact = [];

    public function test_two_verified_cli_requests_create_one_owner_and_one_audit_entry(): void
    {
        RefreshDatabaseState::$migrated = false;
        $sender = new BootstrapInbox;
        $this->app->instance(SmsSender::class, $sender);
        $password = UserFactory::password();
        $bootstrap = static fn (string $mobile) => app(BootstrapPlatformOwner::class)
            ->execute('Test operator', $mobile, $password, $password, static fn () => $sender->code);

        $this->assertConcurrentOutcome(
            static function () use ($bootstrap): void {
                self::assertNotNull($bootstrap('+251911000008'));
            },
            static fn () => $bootstrap('+251911000009') === null ? 'already-created' : 'duplicate',
            'already-created'
        );

        $owner = User::sole();
        self::assertSame(AccountCategory::Owner, $owner->category);
        self::assertSame('+251911000008', $owner->mobile);
        self::assertSame(1, DB::table('access_events')->where('action', 'owner.bootstrap')->count());
    }
}
