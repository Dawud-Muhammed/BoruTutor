<?php

declare(strict_types=1);

namespace Tests\Feature\Content;

use App\Actions\Content\ManagePublicContent;
use App\Enums\AccountCategory;
use App\Jobs\TranslateDraftFields;
use App\Models\BrandingRevision;
use App\Models\User;
use App\Queries\DraftSuggestions;
use App\Queries\PublishedContent;
use App\Queries\TranslationWorkspace;
use App\Services\Ai\AiScope;
use App\Support\Content\SiteFields;
use App\Support\Localization\Languages;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ContentReleaseTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private const TARGETS = ['am', 'om', 'ti', 'so', 'aa'];

    private const RELEASE = '/owner/content/release';

    private const REVIEW = '/owner/content/review';

    private const HEADLINE = 'Discover the right tutor.';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private-media');
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $this->actingAs($this->owner)->withSession(['member_version' => $this->owner->session_version, 'auth.password_confirmed_at' => now()->timestamp]);
    }

    private function english(int $version = 1, string $text = self::HEADLINE): void
    {
        app(ManagePublicContent::class)->draft($this->owner, 'en', $version, ['headline' => $text] + PublishedContent::initial('en'), PublishedContent::POPULAR);
    }

    private function group(): array
    {
        return ['versions' => array_fill_keys(array_keys(Languages::SUPPORTED), 2), 'sourceVersion' => 2, 'returnTo' => 'en', 'confirmed' => true, 'reason' => 'correction'];
    }

    private function review(string $locale, string $operation = 'keep', int $version = 1): array
    {
        return compact('locale', 'operation', 'version') + ['field' => 'headline', 'sourceVersion' => 2, 'returnTo' => 'en'];
    }

    public function test_tr01_03_08_only_changed_fields_need_review_and_the_owner_can_keep_human_copy_offline(): void
    {
        config(['ai.translation' => false]);
        $this->english();
        $desk = $this->get('/owner/content?locale=so')->assertOk()->inertiaProps('translationDesk');
        foreach (self::TARGETS as $locale) {
            $states = $desk['editions'][$locale]['states'];
            self::assertSame(['headline' => 'outdated'], array_diff($states, ['current']));
            self::assertSame('current', $states['faqOnlineA']);
        }
        foreach (['email', 'name', 'phone'] as $field) {
            self::assertArrayNotHasKey($field, SiteFields::translatable());
            $this->postJson(self::REVIEW, ['field' => $field] + $this->review('am'))->assertUnprocessable();
        }
        $this->postJson(self::REVIEW, $this->review('am'))->assertRedirect();
        $this->postJson(self::REVIEW, $this->review('am'))->assertUnprocessable();
        $this->postJson(self::REVIEW, $this->review('so', 'edit') + ['text' => '<a href="/">bad</a>'])->assertUnprocessable();
        $this->postJson(self::REVIEW, $this->review('so', 'edit') + ['text' => 'Hel macallinka kugu habboon.'])->assertRedirect();
        $states = app(TranslationWorkspace::class)->overview()['editions'];
        self::assertSame('reviewed', $states['am']['states']['headline']);
        self::assertSame('manual', $states['so']['states']['headline']);
        self::assertEquals(PublishedContent::initial('am'), $states['am']['fields']);
        $this->postJson(self::RELEASE, ['versions' => ['en' => 2, 'am' => 2, 'so' => 2]] + $this->group())->assertRedirect();
        self::assertSame('Hel macallinka kugu habboon.', app(PublishedContent::class)->forLocale('so')['fields']['headline']);
        self::assertSame(1, app(PublishedContent::class)->forLocale('aa')['revision']);
        $this->assertDatabaseCount('ai_usage', 0);
    }

    public function test_tr10_11_12_one_invalid_version_rolls_back_the_entire_group_including_brand_and_history(): void
    {
        $this->english();
        foreach (self::TARGETS as $locale) {
            $this->postJson(self::REVIEW, $this->review($locale))->assertRedirect();
        }
        $this->post('/owner/branding/draft', ['version' => 0, 'slot' => 'logo', 'asset' => UploadedFile::fake()->image('example.png', 512, 512)])->assertSessionHasNoErrors();
        $group = $this->group() + ['brandingVersion' => 1];
        $bad = $group;
        $bad['versions']['aa'] = 3;
        $this->postJson(self::RELEASE, $bad)->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->postJson(self::RELEASE, ['confirmed' => false] + $group)->assertUnprocessable();
        $this->postJson(self::RELEASE, ['brandingVersion' => 2] + $group)->assertUnprocessable();
        $this->assertDatabaseCount('content_releases', 0);
        $this->assertDatabaseMissing('access_events', ['action' => 'content.published']);
        self::assertNull(BrandingRevision::sole()->published_at);
        foreach (array_keys(Languages::SUPPORTED) as $lang) {
            self::assertSame(1, app(PublishedContent::class)->forLocale($lang)['revision']);
        }
        $this->postJson(self::RELEASE, $group)->assertRedirect();
        $this->postJson(self::RELEASE, $group)->assertUnprocessable();
        $this->seed(DatabaseSeeder::class);
        foreach (array_keys(Languages::SUPPORTED) as $lang) {
            self::assertSame(3, app(PublishedContent::class)->forLocale($lang)['revision']);
        }
        $this->assertDatabaseCount('content_releases', 1);
        $this->assertDatabaseCount('public_content_revisions', 12);
        self::assertNotNull(BrandingRevision::sole()->published_at);
        $this->english(3, 'A later draft.');
        $desk = app(TranslationWorkspace::class)->overview();
        self::assertSame('outdated', $desk['editions']['so']['states']['headline']);
        $undo = ['versions' => ['en' => 4] + array_fill_keys(self::TARGETS, 3), 'sourceVersion' => 4, 'brandingVersion' => 2, 'undo' => $desk['restorable'][0]['id']] + $group;
        $this->postJson(self::RELEASE, ['versions' => ['en' => 4]] + $undo)->assertUnprocessable();
        $this->postJson(self::RELEASE, $undo)->assertRedirect();
        $this->assertDatabaseCount('public_content_revisions', 18);
        $this->assertDatabaseCount('content_releases', 2);
        self::assertSame([], BrandingRevision::orderByDesc('version')->firstOrFail()->assets());
        foreach (array_keys(Languages::SUPPORTED) as $lang) {
            self::assertEquals(PublishedContent::initial($lang), app(PublishedContent::class)->forLocale($lang)['fields']);
        }
        self::assertSame('current', app(TranslationWorkspace::class)->overview()['editions']['am']['states']['headline']);
    }

    public function test_disjoint_live_groups_can_be_restored_independently(): void
    {
        foreach ([['am', 'ti'], ['so', 'aa']] as $languages) {
            foreach ($languages as $locale) {
                $this->postJson(self::REVIEW, ['sourceVersion' => 1] + $this->review($locale))->assertRedirect();
            }
            $this->postJson(self::RELEASE, ['versions' => array_fill_keys($languages, 2), 'sourceVersion' => 1] + $this->group())->assertRedirect();
        }
        $available = app(TranslationWorkspace::class)->overview()['restorable'];
        self::assertCount(2, $available);
        $undo = ['versions' => ['am' => 3, 'ti' => 3], 'sourceVersion' => 1, 'undo' => $available[1]['id']] + $this->group();
        $this->postJson(self::RELEASE, $undo)->assertRedirect();
        self::assertSame(4, app(PublishedContent::class)->forLocale('am')['revision']);
        self::assertSame(3, app(PublishedContent::class)->forLocale('so')['revision']);
        $this->postJson(self::RELEASE, $undo)->assertUnprocessable();
    }

    public function test_private_suggestions_require_human_review_before_any_publication(): void
    {
        config(['ai.translation' => true, 'ai.fake' => true, 'ai.demo' => true]);
        Queue::fake();
        $this->english();
        $this->withHeader('X-AI-Scope', AiScope::forActor($this->owner))->postJson('/owner/content/translations', [
            'sourceVersion' => 2, 'confirmed' => true, 'targets' => ['am' => 1], 'fields' => ['am' => ['headline']],
        ])->assertOk();
        foreach (Queue::pushed(TranslateDraftFields::class) as $job) {
            app()->call([$job, 'handle']);
        }
        $entry = app(DraftSuggestions::class)->forOwner($this->owner)['am']['headline'];
        $this->postJson(self::REVIEW, $this->review('am', 'apply') + ['suggestion' => $entry['id']])->assertRedirect();
        $this->assertSame('unreviewed', app(TranslationWorkspace::class)->overview()['editions']['am']['states']['headline']);
        $this->get('/')->assertDontSee($entry['text'])->assertInertia(fn ($p) => $p->missing('translationDesk')->missing('suggestions'));
        $group = ['versions' => ['en' => 2, 'am' => 2]] + $this->group();
        $this->postJson(self::RELEASE, $group)->assertUnprocessable();
        $this->postJson('/owner/content/am/publish', ['version' => 2, 'reason' => 'other', 'retain' => true, 'sourceVersion' => 2])->assertUnprocessable();
        $this->postJson(self::REVIEW, $this->review('am', 'keep', 2))->assertRedirect();
        $this->postJson(self::RELEASE, ['versions' => ['en' => 2, 'am' => 3]] + $group)->assertRedirect();
        self::assertSame($entry['text'], app(PublishedContent::class)->forLocale('am')['fields']['headline']);
    }

    public function test_direct_release_and_review_are_owner_only_and_require_a_recent_password(): void
    {
        $this->withSession(['auth.password_confirmed_at' => 0])->postJson(self::RELEASE, $this->group())->assertStatus(423);
        foreach ([AccountCategory::Member, AccountCategory::Staff] as $type) {
            $actor = User::factory()->withTwoFactor()->create(['category' => $type]);
            $this->actingAs($actor)->withSession(['member_version' => $actor->session_version, 'auth.password_confirmed_at' => now()->timestamp]);
            $this->postJson(self::RELEASE, $this->group())->assertForbidden();
            $this->postJson(self::REVIEW, $this->review('am'))->assertForbidden();
        }
        self::assertSame(0, DB::table('content_releases')->count());
    }
}
