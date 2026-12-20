<?php

declare(strict_types=1);

namespace Tests\Feature\Translations;

use App\Actions\Content\ManagePublicContent;
use App\Enums\AccountCategory;
use App\Jobs\TranslateContent;
use App\Models\ContentTranslation;
use App\Models\PublicContentRevision;
use App\Models\TranslationSource;
use App\Models\User;
use App\Queries\PublishedContent;
use App\Services\Ai\AiScope;
use Database\Seeders\PublicContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class SiteSuggestionTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/owner/content/translation';

    private const POLL = self::URL.'?locale=am&field=description';

    private const REQUEST = ['locale' => 'am', 'field' => 'description', 'edition' => 1];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.translation' => true, 'ai.assistant' => false, 'ai.fake' => true, 'ai.demo' => true]);
        $this->seed(PublicContentSeeder::class);
        Queue::fake();
        Http::preventStrayRequests();
        $this->owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
    }

    private function signIn(User $actor): void
    {
        $this->actingAs($actor->refresh())->withSession(['member_version' => $actor->session_version, 'auth.password_confirmed_at' => now()->timestamp])
            ->withHeader('X-AI-Scope', AiScope::forActor($actor));
    }

    public function test_only_confirmed_owner_can_request_a_supported_published_field(): void
    {
        $this->getJson(self::POLL)->assertUnauthorized();
        $this->signIn(User::factory()->create());
        $this->postJson(self::URL, self::REQUEST)->assertForbidden();
        $this->signIn($this->owner);
        foreach ([['text' => 'private draft'], ['field' => 'email'], ['locale' => 'en'], ['edition' => null], ['edition' => '1'], ['retry' => 'yes']] as $override) {
            $this->postJson(self::URL, $override + self::REQUEST)->assertUnprocessable();
        }
        $this->postJson(self::URL, ['edition' => 9] + self::REQUEST)->assertConflict();
        $this->withHeader('X-AI-Scope', 'other')->postJson(self::URL, self::REQUEST)->assertConflict();
        $this->withSession(['auth.password_confirmed_at' => now()->subHour()->timestamp])->postJson(self::URL, self::REQUEST)->assertStatus(423);
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('translation_sources', 0);
    }

    public function test_published_source_is_explicit_cached_and_never_published_automatically(): void
    {
        $this->signIn($this->owner);
        $current = app(PublishedContent::class);
        $before = $current->forLocale('am');
        $fields = PublishedContent::initial('en');
        $draft = app(ManagePublicContent::class)->draft($this->owner, 'en', 1, ['description' => 'Private draft.'] + $fields, []);
        $this->getJson(self::POLL)->assertOk()->assertJsonPath('edition', 1)
            ->assertJsonPath('original', $fields['description'])->assertJsonPath('status', 'original');
        $this->assertDatabaseCount('translation_sources', 0);
        Queue::assertNothingPushed();
        for ($i = 0; $i < 2; $i++) {
            $this->postJson(self::URL, self::REQUEST)->assertOk()->assertJsonPath('status', 'pending');
        }
        Queue::assertPushed(TranslateContent::class, 1);
        $audit = DB::table('access_events')->where('action', 'content.suggestion')->first();
        $release = PublicContentRevision::where('locale', 'en')->whereNotNull('published_at')->sole();
        $this->assertSame((string) $release->id, $audit->reference);
        $this->assertSame(['version' => $release->version], json_decode($audit->after, true, flags: JSON_THROW_ON_ERROR));
        $source = TranslationSource::sole();
        $this->assertSame('en', $source->language);
        $this->assertSame($fields['description'], $source->original);
        $this->getJson('/translations/'.$source->id.'?locale=am')->assertNotFound();
        app()->call([Queue::pushed(TranslateContent::class)->sole(), 'handle']);
        $this->getJson(self::POLL)->assertOk()->assertJsonPath('status', 'ready')
            ->assertJsonPath('text', PublishedContent::initial('am')['description'])->assertJsonPath('provider', 'simulation');
        $this->postJson(self::URL, self::REQUEST)->assertOk()->assertJsonPath('status', 'ready');
        Queue::assertPushed(TranslateContent::class, 1);
        $this->assertDatabaseCount('ai_usage', 1);
        $this->assertSame($before, $current->forLocale('am'));
        $this->assertNull($draft->refresh()->published_at);
        app(ManagePublicContent::class)->publish($this->owner, 'en', $draft->version, 'correction');
        $this->postJson(self::URL, self::REQUEST)->assertConflict();
        $this->getJson(self::POLL)->assertOk()->assertJsonPath('status', 'original')->assertJsonPath('original', 'Private draft.');
        Http::assertNothingSent();
    }

    public function test_source_replacement_before_worker_dispatch_invalidates_the_job(): void
    {
        $this->signIn($this->owner);
        $this->postJson(self::URL, self::REQUEST)->assertOk();
        $content = app(ManagePublicContent::class);
        $draft = $content->draft($this->owner, 'en', 1, ['description' => 'New passage.'] + PublishedContent::initial('en'), []);
        $content->publish($this->owner, 'en', $draft->version, 'correction');
        app()->call([Queue::pushed(TranslateContent::class)->sole(), 'handle']);
        $this->assertSame(0, ContentTranslation::count());
        $this->assertDatabaseCount('ai_usage', 0);
        Http::assertNothingSent();
    }

    public function test_disabled_mode_and_non_loopback_requests_are_refused(): void
    {
        $this->signIn($this->owner);
        $this->getJson(self::POLL, ['Forwarded' => 'for=unknown'])->assertNotFound();
        config(['ai.translation' => false]);
        $this->postJson(self::URL, self::REQUEST)->assertNotFound();
        Queue::assertNothingPushed();
    }
}
