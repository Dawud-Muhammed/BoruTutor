<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Actions\Media\ChangeProfilePhoto;
use App\Models\Media;
use App\Models\User;
use Illuminate\Console\Application;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class ScheduledPruningTest extends TestCase
{
    use RefreshDatabase;

    // The scheduler's child process needs to see the committed fixtures.
    protected array $connectionsToTransact = [];

    public function test_hourly_schedule_only_removes_expired_unreferenced_uploads(): void
    {
        RefreshDatabaseState::$migrated = false;
        $event = collect(app(Schedule::class)->events())->sole(
            fn (Event $event) => $event->command === Application::formatCommandString('media:prune')
        );
        $this->assertSame('0 * * * *', $event->expression);
        $this->travelTo(now()->startOfHour());
        $this->assertTrue($event->isDue($this->app));
        $this->travel(1)->minute();
        $this->assertFalse($event->isDue($this->app));
        $this->travelBack();

        $disk = Storage::fake('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('photos'));
        Queue::fake();
        $member = User::factory()->create();
        $photos = app(ChangeProfilePhoto::class);
        foreach ([0, 1, 2] as $revision) {
            $photos->replace($member, $revision, UploadedFile::fake()->image('portrait.png'));
        }
        [$expired, $pending, $active] = Media::orderBy('id')->get();
        $expired->forceFill(['status' => 'staged', 'delete_after' => now()->subMinute()])->save();
        $pending->forceFill(['status' => 'staged', 'delete_after' => now()->addHour()])->save();
        $activeBytes = $disk->get($active->storage_key);

        $this->artisan('media:prune --dry-run')->expectsOutput('Eligible files: 1')->assertSuccessful();
        $this->assertDatabaseCount('media', 3);
        $disk->assertExists([$expired->storage_key, $pending->storage_key, $active->storage_key]);
        $this->assertDatabaseMissing('security_events', ['event' => 'photo.pruned']);

        // Pin the actual scheduled command to the same guarded database and fake disk.
        $db = DB::connection()->getConfig();
        $schedule = new Process([
            PHP_BINARY, 'artisan', 'schedule:test', '--name=media:prune', '--env=testing', '--no-interaction',
        ], base_path(), [
            'APP_ENV' => 'testing',
            'APP_CONFIG_CACHE' => $disk->path('unused-config.php'),
            'MEDIA_ROOT' => $disk->path(''),
            'DB_CONNECTION' => 'pgsql',
            'DB_URL' => '',
            'DB_HOST' => $db['host'],
            'DB_PORT' => (string) $db['port'],
            'DB_DATABASE' => 'borututor_test',
            'DB_USERNAME' => 'borututor_test',
            'DB_PASSWORD' => $db['password'],
        ]);
        $schedule->mustRun();
        $this->assertModelMissing($expired);
        $disk->assertMissing($expired->storage_key);
        $this->assertDatabaseHas('security_events', ['event' => 'photo.pruned']);

        $schedule->mustRun();
        $this->assertSame(1, DB::table('security_events')->where('event', 'photo.pruned')->count());
        $this->assertModelExists($pending);
        $disk->assertExists($pending->storage_key);
        $this->assertSame($active->public_id, $member->refresh()->photo_uuid);
        $this->assertSame('active', $active->refresh()->status);
        $this->assertSame($activeBytes, $disk->get($active->storage_key));
    }
}
