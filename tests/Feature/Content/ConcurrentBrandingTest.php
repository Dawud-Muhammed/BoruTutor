<?php

declare(strict_types=1);

namespace Tests\Feature\Content;

use App\Actions\Content\ManageBranding;
use App\Enums\AccountCategory;
use App\Models\User;
use App\Queries\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Access\SerializesOperations;
use Tests\TestCase;

final class ConcurrentBrandingTest extends TestCase
{
    use RefreshDatabase, SerializesOperations;

    protected array $connectionsToTransact = [];

    public function test_a_publication_that_waited_for_replacement_cannot_publish_the_unseen_replacement(): void
    {
        RefreshDatabaseState::$migrated = false;
        Storage::fake('private-media');
        $owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $branding = app(ManageBranding::class);
        $replace = static fn (int $version) => $branding->draft($owner, $version, 'logo', UploadedFile::fake()->image('sample.png', 128, 128));
        $replace(0);
        $first = $branding->publish($owner, 1, 'other');
        $replace(2);
        $this->assertConcurrentOutcome(static fn () => $replace(3), static function () use ($branding, $owner): string {
            $branding->publish($owner, 3, 'other');

            return 'published';
        }, ValidationException::class);
        $this->assertSame($first->id, app(Branding::class)->published()->id);
        $this->artisan('media:prune')->assertExitCode(0);
        $this->assertDatabaseCount('media', 2);
        $this->assertCount(2, Storage::disk('private-media')->allFiles());
    }
}
