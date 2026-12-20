<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Actions\Auth\DeleteMemberAccount;
use App\Actions\Media\ChangeProfilePhoto;
use App\Enums\AccountCategory;
use App\Jobs\PrunePhoto;
use App\Models\Media;
use App\Models\User;
use App\Support\Localization\Languages;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

final class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $disk = Storage::fake('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('photos'));
        $this->user = User::factory()->create();
    }

    private function upload(?UploadedFile $file = null, array $params = []): TestResponse
    {
        $user = $this->user->refresh();

        return $this->actingAs($user)->withHeader('X-Photo-Scope', (string) $user->id)
            ->postJson(route('photo.store'), $params + ['revision' => $user->photo_revision, 'photo' => $file ?? UploadedFile::fake()->image('portrait.png', 120, 96)]);
    }

    public function test_photo_upload_replacement_removal_and_authenticated_delivery(): void
    {
        $this->upload()->assertExactJson(['saved' => true]);
        $media = Media::sole();
        $this->assertSame('active', $media->status);
        $this->assertSame($media->public_id, $this->user->refresh()->photo_uuid);
        $this->assertSame(1, $this->user->photo_revision);
        $this->assertSame([$media->storage_key], Storage::disk('private-media')->allFiles());
        $url = route('photo.show', $media->public_id);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $bytes = $response->getContent();
        $this->assertSame([256, 256, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($bytes), 0, 3));
        $this->assertSame(strlen($bytes), $media->byte_size);
        $this->assertSame(hash('sha256', $bytes), $media->sha256);
        $this->get(route('profile.edit'))->assertDontSee($media->storage_key)->assertDontSee('portrait.png')->assertDontSee($media->sha256);

        $this->upload(UploadedFile::fake()->image('photo.webp'), ['zoom' => 250, 'rotation' => 90, 'x' => 100, 'y' => -100])->assertOk();
        $this->assertSame('retired', $media->refresh()->status);
        $this->getJson($url)->assertNotFound();
        $url = route('photo.show', $this->user->refresh()->photo_uuid);
        $this->get($url)->assertOk();
        $this->deleteJson(route('photo.destroy'), ['revision' => 2])->assertOk();
        $this->assertNull($this->user->refresh()->photo_uuid);
        $this->assertSame(3, $this->user->photo_revision);
        $this->getJson($url)->assertNotFound();
        $this->deleteJson(route('photo.destroy'), ['revision' => 2])->assertConflict();
        $this->assertSame(2, DB::table('security_events')->where('event', 'photo.changed')->count());
        $this->assertSame(1, DB::table('security_events')->where('event', 'photo.removed')->count());
    }

    public function test_jpeg_orientation_precedes_crop_and_metadata_is_stripped(): void
    {
        $source = imagecreatetruecolor(128, 64);
        imagefilledrectangle($source, 0, 0, 63, 63, 0xFF0000);
        imagefilledrectangle($source, 64, 0, 127, 63, 0x0000FF);
        ob_start();
        imagejpeg($source);
        $jpeg = ob_get_clean();
        $metadata = "Exif\0\0II".pack('vVvvvVVV', 42, 8, 1, 0x112, 3, 1, 6, 0).'location-private';
        $bytes = "\xff\xd8\xff\xe1".pack('n', strlen($metadata) + 2).$metadata.substr($jpeg, 2);
        $this->upload(UploadedFile::fake()->createWithContent('ሰላም.jpg', $bytes), ['y' => -100])->assertOk();
        $result = $this->get(route('photo.show', $this->user->refresh()->photo_uuid))->assertOk()->getContent();
        $this->assertStringNotContainsString('location-private', $result);
        $this->assertStringNotContainsString('Exif', $result);
        $image = imagecreatefromstring($result);
        $this->assertGreaterThan(220, (imagecolorat($image, 220, 180) >> 16) & 255);
    }

    public function test_disguised_unsafe_and_damaged_uploads_never_reach_private_storage(): void
    {
        $png = UploadedFile::fake()->image('safe.png')->get();
        foreach ([
            ['photo.jpg', $png], ['photo.php.png', $png], ['../../photo.png', $png],
            ['photo.svg', '<svg/>'], ['photo.png', '<?php'], ['photo.png', $png.'append'],
            ['photo.png', substr($png, 0, 36).substr($png, -12)],
        ] as [$name, $bytes]) {
            $this->upload(UploadedFile::fake()->createWithContent($name, $bytes))->assertUnprocessable()->assertDontSee($name);
        }
        $this->assertDatabaseCount('media', 0);
        $this->assertSame([], Storage::disk('private-media')->allFiles());
    }

    public function test_size_dimensions_controls_and_frequency_are_bounded(): void
    {
        $this->upload(UploadedFile::fake()->image('large.png')->size(2049))->assertStatus(413);
        $this->upload(UploadedFile::fake()->image('wide.jpg', 8193, 1))->assertUnprocessable();
        config(['media.max_pixels' => 9999]);
        $this->upload(UploadedFile::fake()->image('many.png', 100, 100))->assertUnprocessable();
        foreach ([['rotation' => 18], ['x' => 101], ['y' => -101], ['zoom' => 900], ['purpose' => 'evidence']] as $params) {
            $this->upload(params: $params)->assertUnprocessable();
        }
        $this->upload()->assertTooManyRequests();
        $this->assertDatabaseCount('media', 0);
    }

    public function test_localized_rejection_and_valid_previous_photo_survive_failed_replacement(): void
    {
        $this->upload()->assertOk();
        $uuid = $this->user->refresh()->photo_uuid;
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $this->user->forceFill(['locale' => $locale])->save();
            $this->upload(UploadedFile::fake()->createWithContent('bad.png', 'broken'))->assertUnprocessable()
                ->assertJsonPath('message', __('photo.photoInvalid', [], $locale));
        }
        $this->assertSame($uuid, $this->user->refresh()->photo_uuid);
        $this->get(route('photo.show', $uuid))->assertOk();
        $this->assertDatabaseCount('media', 1);
    }

    public function test_guests_other_members_staff_and_owner_cannot_read_or_modify_another_photo(): void
    {
        $this->postJson(route('photo.store'))->assertUnauthorized();
        $this->deleteJson(route('photo.destroy'))->assertUnauthorized();
        $this->getJson(route('photo.show', fake()->uuid()))->assertUnauthorized();
        $this->upload()->assertOk();
        $uuid = $this->user->refresh()->photo_uuid;
        foreach (AccountCategory::cases() as $category) {
            $other = User::factory()->withTwoFactor()->create(['category' => $category]);
            $this->actingAs($other)->getJson(route('photo.show', $uuid))->assertNotFound();
            $this->postJson(route('photo.store'), ['revision' => 1])->assertForbidden();
            $this->deleteJson(route('photo.destroy'), ['revision' => 1])->assertForbidden();
            $this->withHeader('X-Photo-Scope', (string) $other->id)->postJson(route('photo.store'), ['owner_id' => $this->user->id])->assertUnprocessable();
            $this->withHeader('X-Photo-Scope', (string) $this->user->id);
        }
        $this->assertSame($uuid, $this->user->refresh()->photo_uuid);
    }

    public function test_suspension_invalidates_stale_actor_on_read_and_before_mutation(): void
    {
        $this->upload()->assertOk();
        $stale = $this->user->fresh();
        $this->user->refresh()->forceFill(['suspended_at' => now()])->save();
        $this->getJson(route('photo.show', $this->user->photo_uuid))->assertForbidden();
        $this->expectException(AuthorizationException::class);
        app(ChangeProfilePhoto::class)->remove($stale, 1);
    }

    public function test_stale_replace_or_remove_cannot_overwrite_a_newer_photo(): void
    {
        $this->upload()->assertOk();
        $media = Media::sole();
        $this->upload(params: ['revision' => 0])->assertConflict();
        $this->deleteJson(route('photo.destroy'), ['revision' => 0])->assertConflict();
        $this->assertSame($media->public_id, $this->user->refresh()->photo_uuid);
        $this->assertSame(1, $this->user->photo_revision);
        $this->assertDatabaseCount('media', 1);
    }

    public function test_caller_rollback_cannot_leave_a_file_without_its_reservation(): void
    {
        DB::beginTransaction();
        app(ChangeProfilePhoto::class)->replace($this->user, 0, UploadedFile::fake()->image('portrait.png'));
        $this->assertCount(1, Storage::disk('private-media')->allFiles());
        DB::rollBack();
        $this->assertSame([], Storage::disk('private-media')->allFiles());
        $this->assertDatabaseCount('media', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_oversized_or_corrupt_derivatives_are_not_served(): void
    {
        $this->upload()->assertOk();
        $media = Media::sole();
        $url = route('photo.show', $this->user->refresh()->photo_uuid);
        foreach ([$media->byte_size, $media->byte_size + 1] as $size) {
            Storage::disk('private-media')->put($media->storage_key, str_repeat('!', $size));
            $this->getJson($url)->assertStatus(503)->assertDontSee($media->storage_key);
        }
    }

    public function test_storage_failure_is_redacted_and_preserves_current_photo(): void
    {
        $this->upload()->assertOk();
        $media = Media::sole();
        Storage::shouldReceive('disk')->once()->andThrow(new RuntimeException('private path'));
        $this->upload()->assertStatus(503)->assertDontSee('private path');
        $this->assertSame($media->public_id, $this->user->refresh()->photo_uuid);
        $this->assertDatabaseHas('media', ['status' => 'failed']);
    }

    public function test_database_failure_after_file_write_rolls_back_activation_and_leaves_retryable_cleanup(): void
    {
        $this->upload()->assertOk();
        $old = Media::sole();
        DB::statement("ALTER TABLE security_events ADD CONSTRAINT test_roll_back_photo CHECK (event <> 'photo.changed') NOT VALID");
        $this->upload()->assertStatus(503);
        $this->assertSame($old->public_id, $this->user->refresh()->photo_uuid);
        $this->assertSame('active', $old->refresh()->status);
        $this->assertDatabaseHas('media', ['status' => 'failed']);
        $this->assertCount(2, Storage::disk('private-media')->allFiles());
        $this->artisan('media:prune')->assertSuccessful();
        $this->assertSame([$old->storage_key], Storage::disk('private-media')->allFiles());
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_database_worker_rechecks_deletion_and_replaying_the_job_preserves_the_current_photo(): void
    {
        $this->upload()->assertOk();
        $previous = Media::sole();
        $this->upload()->assertOk();
        $active = Media::where('status', 'active')->sole();
        $queue = Queue::connection('database');
        $queue->pop()->fire();
        $payload = DB::table('jobs')->orderBy('id')->value('payload');
        $this->assertStringContainsString(PrunePhoto::class, json_decode($payload, true)['displayName']);
        $this->assertStringNotContainsString($previous->public_id, $payload);
        $queue->pop()->fire();
        $queue->pop()->fire();
        $queue->pushRaw($payload);
        $queue->pop()->fire();
        $this->assertDatabaseCount('media', 1);
        $this->assertSame([$active->storage_key], Storage::disk('private-media')->allFiles());
        $this->assertSame(1, DB::table('security_events')->where('event', 'photo.pruned')->count());
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_cleanup_honors_retention_and_references_and_handles_deleted_accounts(): void
    {
        $this->upload()->assertOk();
        $old = Media::sole();
        $old->forceFill(['retain_until' => now()->addDay()])->save();
        $this->upload()->assertOk();
        $this->artisan('media:prune')->assertSuccessful();
        $this->assertDatabaseCount('media', 2);
        $this->travel(2)->days();
        $this->artisan('media:prune --dry-run')->expectsOutput('Eligible files: 1')->assertSuccessful();
        Storage::disk('private-media')->assertExists($old->storage_key);
        $this->artisan('media:prune')->assertSuccessful();
        $this->assertDatabaseCount('media', 1);
        $this->get(route('photo.show', $this->user->refresh()->photo_uuid))->assertOk();
        app(DeleteMemberAccount::class)->execute($this->user);
        $this->artisan('media:prune')->assertSuccessful();
        $this->assertSame([], Storage::disk('private-media')->allFiles());
        $this->assertDatabaseCount('media', 0);
    }

    public function test_interrupted_staging_and_cleanup_can_be_retried_without_deleting_live_media(): void
    {
        $this->upload()->assertOk();
        $media = Media::sole();
        $this->upload()->assertOk();
        $media->forceFill(['status' => 'staged', 'delete_after' => now()->addHour()])->save();
        $this->getJson(route('photo.show', $media->public_id))->assertNotFound();
        $this->artisan('media:prune')->assertSuccessful();
        $this->assertDatabaseCount('media', 2);
        $this->travel(2)->hours();
        $disk = Storage::disk('private-media');
        $manager = Storage::getFacadeRoot();
        Storage::shouldReceive('disk')->once()->andThrow(new RuntimeException('disk down'));
        $this->artisan('media:prune')->assertFailed();
        Storage::swap($manager);
        $this->assertDatabaseCount('media', 2);
        $disk->delete($media->storage_key);
        $this->artisan('media:prune')->assertSuccessful();
        $this->artisan('media:prune')->assertSuccessful();
        $this->assertSame(1, count($disk->allFiles()));
        $this->assertDatabaseCount('media', 1);
    }
}
