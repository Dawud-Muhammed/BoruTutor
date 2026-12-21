<?php

declare(strict_types=1);

namespace Tests\Feature\Content;

use App\Actions\Content\ManagePublicContent;
use App\Enums\AccountCategory;
use App\Models\PublicContentRevision;
use App\Models\User;
use App\Queries\PublishedContent;
use App\Support\Content\SiteFields;
use App\Support\Localization\Languages;
use Database\Seeders\PublicContentSeeder;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

final class PublicContentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferenceSeeder::class);
        $this->owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
    }

    private function login(User $actor): void
    {
        $this->actingAs($actor)->withSession([
            'member_version' => $actor->session_version, 'auth.password_confirmed_at' => now()->timestamp,
        ]);
    }

    private function draft(int $version, string $headline): array
    {
        return ['version' => $version, 'fields' => ['headline' => $headline] + PublishedContent::initial('en'),
            'popular' => ['subjectMath', 'subjectPhysics']];
    }

    public function test_marketplace_copy_is_a_field_suggestion_and_never_an_automatic_release(): void
    {
        $this->login($this->owner);
        $keys = ['workBody', 'howChoose', 'faqAvailabilityA'];
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $edition = PublishedContent::initial($locale);
            $earlier = array_fill_keys($keys, 'Earlier wording') + $edition;
            PublicContentRevision::forceCreate(['locale' => $locale, 'version' => 1, 'fields' => $earlier, 'popular' => [], 'published_at' => now()]);
            $this->get(route('owner.content', ['locale' => $locale]))->assertOk()
                ->assertInertia(fn ($page) => $page->where('edition.marketplace', array_intersect_key($edition, array_flip($keys))));
            $draft = app(ManagePublicContent::class)->draft($this->owner, $locale, 1, $edition, []);
            self::assertNull($draft->published_at);
            self::assertSame('Earlier wording', app(PublishedContent::class)->forLocale($locale)['fields']['workBody']);
            self::assertSame($edition['workBody'], $draft->fields['workBody']);
        }
    }

    public function test_private_draft_edit_preview_publish_restore_audit_and_idempotent_seed(): void
    {
        $this->seed(PublicContentSeeder::class);
        $this->login($this->owner);
        $initial = $this->get('/owner/content?locale=en')->assertOk()->inertiaProps('edition');
        $this->assertSame(1, $initial['version']);
        $this->post('/owner/content/en/draft', $this->draft(1, 'First unpublished headline'))->assertSessionHasNoErrors();
        $draft = $this->get('/owner/content?locale=en')->assertOk()->inertiaProps('edition');
        $this->assertTrue($draft['draft']);
        $this->assertSame(2, $draft['version']);
        $this->assertSame('First unpublished headline', $draft['fields']['headline']);
        $this->get('/')->assertDontSee('First unpublished headline');
        $this->post('/owner/content/en/draft', $this->draft(2, 'Updated headline'))->assertSessionHasNoErrors();
        $this->postJson('/owner/content/en/draft', $this->draft(2, 'Late edit'))->assertUnprocessable()->assertJsonValidationErrors('version');
        $preview = '/owner/content/'.$draft['id'].'/preview';
        $this->get($preview.'?version=2')->assertConflict();
        $this->get($preview.'?version=3.5')->assertUnprocessable();
        $response = $this->get($preview.'?page=home&version=3')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn ($page) => $page->where('preview', true)->where('site.fields.headline', 'Updated headline'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get($preview.'?page=https://example.org')->assertNotFound();
        $this->get('/')->assertDontSee('Updated headline');
        $release = ['version' => 3, 'reason' => 'correction'];
        $this->post('/owner/content/en/publish', $release)->assertSessionHasNoErrors();
        $this->postJson('/owner/content/en/publish', $release)->assertUnprocessable();
        $this->seed(PublicContentSeeder::class);
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->where('site.fields.headline', 'Updated headline')
            ->where('site.popular', ['subjectMath', 'subjectPhysics'])->missing('history')->missing('site.creator_id'));
        $this->assertDatabaseHas('public_content_revisions', [
            'id' => $draft['id'], 'version' => 4, 'editor_id' => $this->owner->id,
            'publisher_id' => $this->owner->id, 'creator_id' => $this->owner->id,
        ]);
        $restore = ['version' => 4, 'reason' => 'other'];
        $foreign = PublicContentRevision::where('locale', 'ti')->firstOrFail();
        $this->postJson('/owner/content/en/restore', $restore + ['source' => $foreign->id])->assertUnprocessable();
        $this->post('/owner/content/en/restore', $restore + ['source' => $initial['id']])->assertSessionHasNoErrors();
        $current = $this->get('/owner/content?locale=en')->assertOk()->inertiaProps();
        $this->assertSame(5, $current['edition']['version']);
        $this->assertSame($initial['fields'], $current['edition']['fields']);
        $this->assertSame(3, $current['history']['total']);
        $this->assertDatabaseCount('public_content_revisions', 8);
        $events = DB::table('access_events')->where('target', 'content')->where('outcome', 'success')->orderBy('id')->get();
        $this->assertSame(['content.drafted', 'content.edited', 'content.published', 'content.restored'], $events->pluck('action')->all());
        $this->assertStringNotContainsString('headline', $events->toJson());
        $this->assertCount(4, $events->pluck('request_id')->unique());
    }

    public function test_translation_preview_identifies_the_draft_language_without_changing_account_preferences(): void
    {
        $this->owner->forceFill(['locale' => 'en'])->save();
        $this->login($this->owner);
        $draft = app(ManagePublicContent::class)->draft($this->owner, 'am', 0, PublishedContent::initial('am'), []);
        $this->get('/owner/content/'.$draft->id.'/preview?page=faq&version=1')
            ->assertOk()->assertHeader('Content-Language', 'am')->assertSee('lang="am"', false)
            ->assertInertia(fn ($page) => $page->where('locale', 'am')->where('site.locale', 'am')->where('section', 'faq'));
        $this->get('/owner/content')->assertOk()->assertHeader('Content-Language', 'en')
            ->assertInertia(fn ($page) => $page->where('locale', 'en'));
        $this->assertSame('en', $this->owner->fresh()->locale);
    }

    public function test_public_fallback_uses_only_approved_releases_and_never_an_unpublished_translation(): void
    {
        $changes = app(ManagePublicContent::class);
        $en = $this->draft(0, 'English release');
        $changes->draft($this->owner, 'en', 0, $en['fields'], []);
        $changes->publish($this->owner, 'en', 1, 'other');
        $fields = ['headline' => 'ይፋ ያልሆነ ርዕስ'] + PublishedContent::initial('am');
        $changes->draft($this->owner, 'am', 0, $fields, []);
        $published = app(PublishedContent::class);
        $this->assertSame('en', $published->forLocale('am')['locale']);
        $this->assertSame('English release', $published->forLocale('am')['fields']['headline']);
        $this->get('/', ['Accept-Language' => 'am'])->assertOk()->assertInertia(fn ($page) => $page
            ->where('locale', 'am')->where('site.locale', 'en')->where('site.fields.headline', 'English release'));
        $changes->publish($this->owner, 'am', 1, 'other');
        $this->assertSame('am', $published->forLocale('am')['locale']);
        $this->assertSame($fields['headline'], $published->forLocale('am')['fields']['headline']);
        $this->assertSame('English release', $published->forLocale('en')['fields']['headline']);
        $this->assertSame('en', $published->forLocale('../am')['locale']);
    }

    public function test_every_initial_language_is_complete_and_reseeding_cannot_change_an_active_draft(): void
    {
        $this->seed(PublicContentSeeder::class);
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $values = app(PublishedContent::class)->forLocale($locale);
            $this->assertSame($locale, $values['locale']);
            $this->assertSame(PublishedContent::POPULAR, $values['popular']);
            $this->assertEquals(SiteFields::validate(PublishedContent::initial($locale), true), $values['fields']);
        }
        $this->login($this->owner);
        $this->post('/owner/content/en/draft', $this->draft(1, ''))->assertSessionHasNoErrors();
        $this->seed(PublicContentSeeder::class);
        $this->assertDatabaseCount('public_content_revisions', 7);
        $this->postJson('/owner/content/en/publish', ['version' => 2, 'reason' => 'correction'])->assertUnprocessable();
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->where('site.fields.headline', 'Find your tutor.'));
        $this->assertDatabaseMissing('access_events', ['action' => 'content.published']);
    }

    public function test_all_routes_refuse_unconfirmed_unauthorised_stale_and_suspended_actors(): void
    {
        $this->seed(PublicContentSeeder::class);
        $draft = app(ManagePublicContent::class)->draft($this->owner, 'en', 1, $this->draft(1, 'Private release')['fields'], []);
        $preview = '/owner/content/'.$draft->id.'/preview';
        $this->getJson($preview)->assertUnauthorized()->assertDontSee('Private release');
        $this->postJson('/owner/content/en/draft', [])->assertUnauthorized();
        $this->actingAs($this->owner)->getJson('/owner/content')->assertStatus(423);
        $this->postJson('/owner/content/en/publish', ['version' => 2, 'reason' => 'team'])->assertStatus(423);
        $staff = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Staff]);
        foreach ([User::factory()->create(), $staff] as $actor) {
            $this->login($actor);
            $this->get('/owner/content')->assertForbidden();
            $this->get($preview)->assertForbidden()->assertDontSee('Private release');
            foreach (['draft', 'publish', 'restore'] as $method) {
                $this->postJson('/owner/content/en/'.$method, [])->assertForbidden();
            }
            $this->assertDatabaseHas('access_events', ['actor_id' => $actor->id, 'outcome' => 'denied']);
        }
        $this->login($this->owner);
        $this->withSession(['member_version' => 45])->getJson($preview)->assertForbidden();
        $this->owner->forceFill(['suspended_at' => now()])->save();
        $this->login($this->owner);
        $this->getJson($preview)->assertForbidden();
        $this->assertNull($draft->fresh()->published_at);
    }

    public function test_executable_text_unknown_fields_unsafe_contacts_and_retired_subjects_fail_closed(): void
    {
        $this->login($this->owner);
        $base = $this->draft(0, 'Title');
        foreach ([
            ['headline' => '<script>alert(1)</script>'], ['headline' => 'javaScript:alert(1)'], ['headline' => '{{code}}'],
            ['footer' => "\u{202e}danger"], ['description' => 'https://example.org'], ['name' => str_repeat('a', 46)],
            ['email' => 'a@b.test?bcc=s@b.test'], ['phone' => '+251912345678;redirect'], ['faqAccountQ' => ['bad']],
            ['APP_KEY' => 'secret'], ['commission' => '95'],
        ] as $update) {
            $this->postJson('/owner/content/en/draft', ['fields' => $update + $base['fields']] + $base)->assertUnprocessable();
        }
        foreach ([['subjectMath', 'subjectMath'], ['areaBahirDar'], ['unknown'], [false], ['subjectPhysics', 'subjectMath', 'subjectHistory', 'subjectEnglish']] as $invalid) {
            $this->postJson('/owner/content/en/draft', ['popular' => $invalid] + $base)->assertUnprocessable();
        }
        $this->postJson('/owner/content/en/draft', ['version' => true] + $base)->assertUnprocessable();
        $this->postJson('/owner/content/en/draft', ['published_at' => 'now'] + $base)->assertUnprocessable();
        $this->assertDatabaseCount('public_content_revisions', 0);
        $this->post('/owner/content/en/draft', $base)->assertSessionHasNoErrors();
        DB::table('reference_values')->where('code', 'subjectMath')->update(['active' => false]);
        $this->postJson('/owner/content/en/publish', ['version' => 1, 'reason' => 'other'])->assertUnprocessable();
        $this->assertDatabaseMissing('access_events', ['action' => 'content.published']);
    }

    public function test_a_failed_audit_rolls_publication_back_and_published_history_is_immutable(): void
    {
        $this->seed(PublicContentSeeder::class);
        $changes = app(ManagePublicContent::class);
        $draft = $changes->draft($this->owner, 'en', 1, $this->draft(1, 'A test release')['fields'], []);
        DB::statement("ALTER TABLE access_events ADD CONSTRAINT reject_content_publish CHECK (action <> 'content.published') NOT VALID");
        try {
            $changes->publish($this->owner, 'en', $draft->version, 'other');
            self::fail('A publication without its audit event must fail');
        } catch (QueryException) {
            $this->assertNull($draft->fresh()->published_at);
            $this->assertDatabaseHas('access_events', ['action' => 'access.failed']);
        }
        foreach (['UPDATE public_content_revisions SET version = 8 WHERE published_at IS NOT NULL',
            'DELETE FROM public_content_revisions', 'TRUNCATE public_content_revisions'] as $statement) {
            try {
                DB::transaction(static fn () => DB::statement($statement));
                self::fail('History must be protected');
            } catch (QueryException $e) {
                $this->assertSame('P0001', $e->errorInfo[0]);
            }
        }
        $this->assertSame(1, app(PublishedContent::class)->forLocale('en')['revision']);
        $this->expectException(LogicException::class);
        $migration = require database_path('migrations/2026_12_23_000001_create_public_content_revisions_table.php');
        $migration->down();
    }
}
