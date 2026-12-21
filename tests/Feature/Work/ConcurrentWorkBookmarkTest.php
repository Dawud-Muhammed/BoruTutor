<?php

declare(strict_types=1);

namespace Tests\Feature\Work;

use App\Actions\Bookmarks\SetRequestBookmark;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Tests\Feature\Access\SerializesOperations;
use Tests\Support\RequestFixtures;
use Tests\TestCase;

final class ConcurrentWorkBookmarkTest extends TestCase
{
    use RefreshDatabase, RequestFixtures, SerializesOperations;

    protected array $connectionsToTransact = [];

    public function test_parallel_saves_produce_one_own_bookmark(): void
    {
        RefreshDatabaseState::$migrated = false;
        $this->seed(DatabaseSeeder::class);
        $member = User::factory()->create();
        $request = $this->openRequest(User::factory()->create());
        $save = static function () use ($member, $request): string {
            app(SetRequestBookmark::class)->execute($member, $request->public_id, true);

            return 'saved';
        };
        $this->assertConcurrentOutcome($save, $save, 'saved');
        $this->assertDatabaseCount('request_bookmarks', 1);
        $this->assertDatabaseHas('request_bookmarks', ['user_id' => $member->id, 'request_id' => $request->id]);
    }
}
