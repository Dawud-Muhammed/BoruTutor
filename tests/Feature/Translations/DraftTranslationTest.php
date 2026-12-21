<?php

declare(strict_types=1);

namespace Tests\Feature\Translations;

use App\Actions\Content\ManagePublicContent;
use App\Contracts\AiProvider;
use App\Enums\AccountCategory;
use App\Exceptions\AiFailure;
use App\Jobs\TranslateDraftFields;
use App\Models\ContentTranslation;
use App\Models\PublicContentRevision;
use App\Models\TranslationSource;
use App\Models\User;
use App\Queries\DraftSuggestions;
use App\Queries\PublishedContent;
use App\Services\Ai\AiScope;
use App\Services\Ai\Simulation;
use Database\Seeders\PublicContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class DraftTranslationTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/owner/content/translations';

    private const NEW_COPY = ['headline' => 'Discover the right tutor.', 'emphasis' => 'Learn with confidence.'];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.translation' => true, 'ai.fake' => true, 'ai.demo' => true]);
        $this->seed(PublicContentSeeder::class);
        Queue::fake();
        Http::preventStrayRequests();
        $this->owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $this->edit('en', self::NEW_COPY);
    }

    private function edit(string $locale, array $overrides): PublicContentRevision
    {
        $page = DraftSuggestions::pages()[$locale];

        return app(ManagePublicContent::class)->draft($this->owner, $locale, $page->version, $overrides + $page->fields, $page->popular);
    }

    private function signIn(User $actor): void
    {
        $this->actingAs($actor)->withSession(['member_version' => $actor->session_version, 'auth.password_confirmed_at' => now()->timestamp])
            ->withHeader('X-AI-Scope', AiScope::forActor($actor));
    }

    private function requestFor(array $locales = ['am'], array $fields = ['headline']): array
    {
        return [
            'sourceVersion' => 2, 'confirmed' => true,
            'targets' => array_fill_keys($locales, 1), 'fields' => array_fill_keys($locales, $fields),
        ];
    }

    private function process(): void
    {
        foreach (Queue::pushed(TranslateDraftFields::class) as $job) {
            app()->call([$job, 'handle']);
        }
    }

    private function suggestions(): array
    {
        return app(DraftSuggestions::class)->forOwner($this->owner);
    }

    public function test_tr02_tr04_tr14_five_languages_batch_by_key_and_reuse_private_results(): void
    {
        $this->signIn($this->owner);
        $locales = ['am', 'om', 'ti', 'so', 'aa'];
        $request = $this->requestFor($locales, ['headline', 'emphasis']);
        $this->postJson(self::URL, $request)->assertOk()->assertJsonPath('suggestions.so.headline.status', 'pending');
        $this->postJson(self::URL, $request)->assertOk();
        Queue::assertPushed(TranslateDraftFields::class, 5);
        $this->assertDatabaseCount('ai_usage', 0);
        $this->process();
        $this->process();
        $response = $this->postJson(self::URL, $request)->assertOk();
        foreach ($locales as $locale) {
            $response->assertJsonPath("suggestions.$locale.headline.status", 'ready')
                ->assertJsonPath("suggestions.$locale.emphasis.status", 'ready');
            self::assertEquals(PublishedContent::initial($locale), app(PublishedContent::class)->forLocale($locale)['fields']);
        }
        $response->assertJsonPath('suggestions.am.headline.text', 'ተስማሚ አስጠኚ ያግኙ።')
            ->assertJsonPath('suggestions.am.emphasis.text', 'በራስ መተማመን ይማሩ።');
        Queue::assertPushed(TranslateDraftFields::class, 5);
        $this->assertDatabaseCount('ai_usage', 5);
        $this->assertDatabaseCount('content_translations', 10);
        $this->assertDatabaseCount('translation_sources', 2);
        foreach (TranslationSource::all() as $source) {
            self::assertFalse($source->public || $source->published || $source->allow_external);
            self::assertNotSame($source->original, $source->getRawOriginal('original'));
            $this->getJson('/translations/'.$source->id.'?locale=am')->assertNotFound();
        }
        $this->get('/')->assertDontSee(self::NEW_COPY['headline']);
        Http::assertNothingSent();
    }

    public function test_tr13_only_current_owner_can_deliberately_select_eligible_saved_fields(): void
    {
        $payload = $this->requestFor();
        $this->postJson(self::URL, $payload)->assertUnauthorized();
        foreach ([AccountCategory::Member, AccountCategory::Staff] as $category) {
            $this->signIn(User::factory()->withTwoFactor()->create(compact('category')));
            $this->postJson(self::URL, $payload)->assertForbidden();
        }
        $this->signIn($this->owner);
        foreach ([
            ['confirmed' => false], ['confirmed' => 1], ['text' => 'unsaved'], ['targets' => ['so' => 1]],
            ['fields' => ['am' => ['headline', 'headline']]], ['fields' => ['am' => ['email']]],
            ['fields' => ['am' => ['phone']]], ['fields' => ['am' => ['name']]], ['terms' => [1]],
        ] as $override) {
            $this->postJson(self::URL, $override + $payload)->assertUnprocessable();
        }
        $this->postJson(self::URL, ['sourceVersion' => 1] + $payload)->assertConflict();
        $this->postJson(self::URL, ['targets' => ['am' => 2]] + $payload)->assertConflict();
        $this->postJson(self::URL, $payload, ['Forwarded' => 'for=unknown'])->assertNotFound();
        $this->postJson(self::URL, $payload, ['X-AI-Scope' => 'other'])->assertConflict();
        $this->withSession(['auth.password_confirmed_at' => now()->subHour()->timestamp])->postJson(self::URL, $payload)->assertStatus(423);
        $this->assertDatabaseCount('translation_sources', 0);
        Queue::assertNothingPushed();
        $this->signIn($this->owner);
        $this->postJson(self::URL, $payload)->assertOk();
        $this->owner->increment('session_version');
        $this->process();
        $this->assertDatabaseCount('ai_usage', 0);
        self::assertSame('failed', ContentTranslation::sole()->status);
    }

    public function test_tr05_response_for_a_changed_english_revision_is_discarded(): void
    {
        $this->signIn($this->owner);
        $this->postJson(self::URL, $this->requestFor())->assertOk();
        $this->mock(AiProvider::class)->shouldReceive('respond')->once()->andReturnUsing(function ($payload) {
            $this->edit('en', ['headline' => 'Meet your next tutor.']);

            return (new Simulation)->respond($payload);
        });
        $this->process();
        self::assertSame([], $this->suggestions());
        self::assertNull(ContentTranslation::sole()->text);
        $this->assertDatabaseCount('ai_usage', 1);
    }

    public function test_tr06_manual_edit_during_the_call_protects_that_field_without_losing_its_sibling(): void
    {
        $this->signIn($this->owner);
        $request = $this->requestFor(['am'], ['headline', 'emphasis']);
        $this->postJson(self::URL, $request)->assertOk();
        $this->mock(AiProvider::class)->shouldReceive('respond')->once()->andReturnUsing(function ($payload) {
            $this->edit('am', ['headline' => 'የእጅ ማስተካከያ']);

            return (new Simulation)->respond($payload);
        });
        $this->process();
        $suggestions = $this->suggestions()['am'];
        self::assertArrayNotHasKey('headline', $suggestions);
        self::assertSame('የእጅ ማስተካከያ', DraftSuggestions::pages()['am']->fields['headline']);
        $id = $suggestions['emphasis']['id'];
        $this->edit('am', ['headline' => 'ተስማሚ አስጠኚ']);
        self::assertSame('በራስ መተማመን ይማሩ።', app(DraftSuggestions::class)->value($this->owner, $id, 'am', 'emphasis'));
        $this->edit('am', ['emphasis' => 'ማስተካከያ']);
        $this->expectException(ValidationException::class);
        app(DraftSuggestions::class)->value($this->owner, $id, 'am', 'emphasis');
    }

    public function test_tr07_partial_result_preserves_ready_languages_and_retries_only_the_failure(): void
    {
        $this->signIn($this->owner);
        $this->mock(AiProvider::class)->shouldReceive('respond')->times(3)->andReturnUsing(static function ($payload) {
            static $failed = false;
            if (! $failed && json_decode($payload['input'], true)['target'] === 'om') {
                $failed = true;
                throw new AiFailure('network');
            }

            return (new Simulation)->respond($payload);
        });
        $request = $this->requestFor(['am', 'om']);
        $this->postJson(self::URL, $request)->assertOk();
        $this->process();
        $before = $this->suggestions();
        self::assertSame('ready', $before['am']['headline']['status']);
        self::assertSame('network', $before['om']['headline']['failure']);
        $this->postJson(self::URL, $request)->assertOk();
        Queue::assertPushed(TranslateDraftFields::class, 2);
        $this->postJson(self::URL, ['retry' => true] + $request)->assertOk();
        Queue::assertPushed(TranslateDraftFields::class, 3);
        $this->process();
        $after = $this->suggestions();
        self::assertSame($before['am'], $after['am']);
        self::assertSame('ready', $after['om']['headline']['status']);
        $this->assertDatabaseCount('ai_usage', 3);
    }

    public function test_tr09_masks_terms_and_rejects_money_placeholder_or_identifier_changes(): void
    {
        $this->signIn($this->owner);
        $this->edit('en', ['description' => 'BoruTutor offers 800 ETB for {name} at Example College in A52.']);
        $request = ['sourceVersion' => 3, 'terms' => ['Example College']] + $this->requestFor(['am'], ['description']);
        $this->postJson(self::URL, $request)->assertOk();
        $this->mock(AiProvider::class)->shouldReceive('respond')->once()->andReturnUsing(static function ($payload) {
            foreach (['800', '{name}', 'Example College', 'A52', 'BoruTutor', self::NEW_COPY['headline']] as $term) {
                self::assertStringNotContainsString($term, $payload['input']);
            }
            $output = json_encode(['source' => 'en', 'target' => 'am', 'translations' => [['field' => 'description', 'text' => 'አዲስ 900 ETB በ A53']]]);

            return ['output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $output]]]]];
        });
        $this->process();
        self::assertSame('unsafe', ContentTranslation::sole()->failure);
        self::assertNull(ContentTranslation::sole()->text);
    }

    public function test_account_limit_survives_session_rotation_and_old_work_cannot_spend_the_new_session(): void
    {
        config(['ai.limits.translation' => 1]);
        $this->signIn($this->owner);
        $this->postJson(self::URL, $this->requestFor(['am']))->assertOk();
        $this->process();
        $this->assertDatabaseCount('ai_usage', 1);
        $this->owner->increment('session_version');
        $this->signIn($this->owner);
        $this->postJson(self::URL, $this->requestFor(['ti']))->assertOk();
        $this->process();
        self::assertSame('limit', $this->suggestions()['ti']['headline']['failure']);
        $this->assertDatabaseCount('ai_usage', 1);
        self::assertSame('ready', $this->suggestions()['am']['headline']['status']);
    }

    public function test_unknown_or_duplicate_response_fields_and_wrong_language_are_rejected(): void
    {
        $this->signIn($this->owner);
        $this->postJson(self::URL, $this->requestFor(['am', 'ti', 'so'], ['headline', 'emphasis']))->assertOk();
        $this->mock(AiProvider::class)->shouldReceive('respond')->times(3)->andReturnUsing(static function ($payload) {
            $result = (new Simulation)->respond($payload);
            $item = &$result['output'][0]['content'][0]['text'];
            $answer = json_decode($item, true);
            match ($answer['target']) {
                'am' => $answer['translations'][0]['field'] = 'email',
                'ti' => $answer['translations'][0]['field'] = $answer['translations'][1]['field'],
                'so' => $answer['target'] = 'om',
            };
            $item = json_encode($answer);

            return $result;
        });
        $this->process();
        $this->assertDatabaseCount('ai_usage', 3);
        self::assertSame(6, ContentTranslation::where('failure', 'invalid')->whereNull('text')->count());
    }

    public function test_private_cache_isolated_between_owners_and_public_suggestions(): void
    {
        $this->signIn($this->owner);
        $this->postJson(self::URL, $this->requestFor())->assertOk();
        $this->process();
        $first = $this->suggestions()['am']['headline']['id'];
        $other = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $this->signIn($other);
        $query = app(DraftSuggestions::class);
        self::assertSame([], $query->forOwner($other));
        $this->postJson(self::URL, $this->requestFor())->assertOk();
        $this->process();
        self::assertNotSame($first, $query->forOwner($other)['am']['headline']['id']);
        $this->assertDatabaseCount('ai_usage', 2);
        $this->expectException(ValidationException::class);
        $query->value($other, $first, 'am', 'headline');
    }
}
