<?php

declare(strict_types=1);

namespace Tests\Feature\Content;

use App\Actions\Content\ManagePublicContent;
use App\Enums\AccountCategory;
use App\Models\User;
use App\Queries\PublishedContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Access\SerializesOperations;
use Tests\TestCase;

final class ConcurrentPublicationTest extends TestCase
{
    use RefreshDatabase, SerializesOperations;

    protected array $connectionsToTransact = [];

    public function test_first_concurrent_draft_wins_and_its_publication_cannot_be_repeated(): void
    {
        RefreshDatabaseState::$migrated = false;
        $owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $writer = app(ManagePublicContent::class);
        $save = static fn (string $title) => $writer->draft($owner, 'en', 0,
            ['headline' => $title] + PublishedContent::initial('en'), []);
        $this->assertConcurrentOutcome(static fn () => $save('First'), static function () use ($save): string {
            $save('Second');

            return 'overwritten';
        }, ValidationException::class);
        $publish = static fn () => $writer->publish($owner, 'en', 1, 'other');
        $this->assertConcurrentOutcome($publish, static function () use ($publish): string {
            $publish();

            return 'repeated';
        }, ValidationException::class);
        self::assertSame('First', app(PublishedContent::class)->forLocale('en')['fields']['headline']);
        self::assertSame(1, DB::table('access_events')->where('action', 'content.published')->count());
        $this->assertDatabaseCount('public_content_revisions', 1);
    }
}
