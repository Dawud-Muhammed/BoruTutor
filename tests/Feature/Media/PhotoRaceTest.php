<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Actions\Media\ChangeProfilePhoto;
use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Access\SerializesOperations;
use Tests\TestCase;

final class PhotoRaceTest extends TestCase
{
    use RefreshDatabase, SerializesOperations;

    protected array $connectionsToTransact = [];

    public function test_only_one_waiting_replacement_can_advance_the_revision(): void
    {
        RefreshDatabaseState::$migrated = false;
        $disk = Storage::fake('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('photos'));
        Queue::fake();
        $actor = User::factory()->create();
        $photo = app(ChangeProfilePhoto::class);
        $photo->replace($actor, 0, UploadedFile::fake()->image('start.png'));
        $this->assertConcurrentOutcome(
            fn () => $photo->replace($actor, 1, UploadedFile::fake()->image('first.png')),
            function () use ($actor, $photo): string {
                try {
                    $photo->replace($actor, 1, UploadedFile::fake()->image('second.png'));

                    return 'unexpected';
                } catch (HttpException $error) {
                    return (string) $error->getStatusCode();
                }
            },
            '409',
        );
        $this->assertSame(2, $actor->refresh()->photo_revision);
        $this->assertSame($actor->photo_uuid, Media::where('status', 'active')->sole()->public_id);
        $this->assertDatabaseCount('media', 2);
        $this->assertCount(2, Storage::disk('private-media')->allFiles());
    }
}
