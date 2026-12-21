<?php

declare(strict_types=1);

namespace Tests\Feature\Discovery;

use App\Actions\Bookmarks\SaveTutorBookmark;
use App\Models\User;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Access\SerializesOperations;
use Tests\Support\ProfileFixtures;
use Tests\TestCase;

final class ConcurrentBookmarkTest extends TestCase
{
    use ProfileFixtures, RefreshDatabase, SerializesOperations;

    protected array $connectionsToTransact = [];

    public function test_simultaneous_saves_commit_one_private_relationship(): void
    {
        RefreshDatabaseState::$migrated = false;
        $disk = Storage::fake('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('evidence'));
        $this->seed(ReferenceSeeder::class);
        $profile = $this->publishedTutor(User::factory()->create());
        $member = User::factory()->create();
        $save = static function () use ($member, $profile): string {
            app(SaveTutorBookmark::class)->execute($member, $profile->public_id);

            return 'saved';
        };
        $this->assertConcurrentOutcome($save, $save, 'saved');
        $this->assertDatabaseCount('tutor_bookmarks', 1);
        $this->assertDatabaseHas('tutor_bookmarks', ['user_id' => $member->id, 'tutor_id' => $profile->user_id]);
    }
}
