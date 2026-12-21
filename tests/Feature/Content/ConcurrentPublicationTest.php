<?php

declare(strict_types=1);

namespace Tests\Feature\Content;

use App\Actions\Content\ManagePublicContent;
use App\Actions\Content\PublishContentRelease;
use App\Enums\AccountCategory;
use App\Models\User;
use App\Queries\PublishedContent;
use Database\Seeders\DatabaseSeeder;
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

    public function test_a_group_waiting_for_a_late_language_edit_cannot_release_any_part_of_the_group(): void
    {
        RefreshDatabaseState::$migrated = false;
        $this->seed(DatabaseSeeder::class);
        $owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $writer = app(ManagePublicContent::class);
        $releases = app(PublishContentRelease::class);
        $versions = [];
        foreach (['en', 'am', 'om', 'ti', 'so', 'aa'] as $locale) {
            $row = $writer->draft($owner, $locale, 1, ['headline' => PublishedContent::initial($locale)['headline'].'!'] + PublishedContent::initial($locale), []);
            $versions[$locale] = $row->version;
        }
        $this->assertConcurrentOutcome(
            static fn () => $writer->draft($owner, 'aa', 2, PublishedContent::initial('aa'), [], 2),
            static function () use ($releases, $owner, $versions): string {
                $releases->execute($owner, $versions, 2, null, 'correction');

                return 'published';
            }, ValidationException::class);
        foreach (array_keys($versions) as $locale) {
            self::assertSame(1, app(PublishedContent::class)->forLocale($locale)['revision']);
        }
        $this->assertDatabaseCount('content_releases', 0);
        $this->assertDatabaseMissing('access_events', ['action' => 'content.published']);
        $releases->execute($owner, ['aa' => 3] + $versions, 2, null, 'correction');
        $this->assertDatabaseCount('content_releases', 1);
        self::assertSame(6, DB::table('access_events')->where('action', 'content.published')->count());
    }
}
