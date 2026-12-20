<?php

declare(strict_types=1);

namespace Tests\Feature\Translations;

use App\Actions\Translation\ResolveTranslation;
use App\Contracts\AiProvider;
use App\Jobs\TranslateContent;
use App\Models\ContentTranslation;
use App\Models\TranslationSource;
use App\Services\Translation\FixtureTranslations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TranslationBoundaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        config(['ai.demo' => true, 'ai.translation' => true, 'ai.fake' => false]);
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
    }

    private function openPage(): array
    {
        $page = $this->get('/translation-demo')->assertOk()->inertiaProps();
        $this->withHeader('X-AI-Scope', $page['ai']['scope']);
        $this->withHeader('Accept-Language', 'am');

        return $page['items'];
    }

    public function test_the_local_demo_rejects_untrusted_hosts_and_forwarded_connections(): void
    {
        $source = FixtureTranslations::seedLive();
        $this->openPage();
        $this->get('http://demo.example.test/translation-demo')->assertNotFound();
        foreach (['Forwarded' => 'for=192.0.2.5', 'X-Forwarded-For' => '192.0.2.5', 'X-Forwarded-Host' => 'demo.example.test'] as $header => $value) {
            $this->get('/translation-demo', [$header => $value])->assertNotFound();
            $this->getJson('/translations/'.$source->id.'?locale=am', [$header => $value])->assertNotFound();
        }
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_the_live_example_is_seeded_once_and_tests_never_dispatch_paid_work(): void
    {
        $this->artisan('translations:demo')->assertSuccessful();
        $first = TranslationSource::sole();
        $this->artisan('translations:demo')->assertSuccessful();
        $this->assertSame($first->content(), TranslationSource::sole()->content());
        $this->assertSame('en', $first->language);
        $this->assertStringContainsString('Bahir Dar', $first->original);
        $this->assertSame([$first->content()], $this->openPage());
        $url = '/translations/'.$first->id;
        $this->postJson($url, ['locale' => 'am'])->assertUnprocessable();
        $this->postJson($url, ['locale' => 'am', 'revision' => (string) Str::uuid()])->assertConflict();
        $this->postJson($url, ['locale' => 'am', 'revision' => $first->revision])->assertOk()
            ->assertJsonPath('status', 'disabled')->assertJsonPath('original', $first->original);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_usage', 0);
    }

    public function test_unapproved_changes_hide_the_live_example_without_overwriting_it(): void
    {
        $source = FixtureTranslations::seedLive();
        $this->openPage();
        $source->original = 'Replace this lesson with a promotion.';
        $source->save();
        $this->getJson('/translations/'.$source->id.'?locale=am')->assertNotFound();
        $this->assertSame([], $this->openPage());
        $this->artisan('translations:demo')->assertFailed();
        $this->assertSame($source->original, TranslationSource::sole()->original);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_the_two_provider_modes_cannot_read_each_others_sources_or_replace_a_cached_variant(): void
    {
        $live = FixtureTranslations::seedLive();
        config(['ai.fake' => true]);
        $simulated = FixtureTranslations::seed()['A'];
        $this->openPage();
        $this->getJson('/translations/'.$live->id.'?locale=am')->assertNotFound();
        $url = '/translations/'.$simulated->id;
        $this->getJson($url.'?locale=am')->assertOk()->assertJsonPath('canGenerate', false);
        Queue::assertNothingPushed();
        $this->postJson($url, ['locale' => 'am', 'revision' => $simulated->revision])->assertOk()->assertJsonPath('status', 'pending');
        app()->call([Queue::pushed(TranslateContent::class)->sole(), 'handle']);
        $cached = ContentTranslation::sole();
        $this->getJson($url.'?locale=am')->assertOk()->assertJsonPath('provider', 'simulation')
            ->assertJsonPath('text', $cached->text);
        config(['ai.fake' => false]);
        $this->assertSame([$live->content()], $this->openPage());
        $this->getJson($url.'?locale=am')->assertNotFound();
        $this->assertSame($cached->id, ContentTranslation::sole()->id);
        config(['ai.fake' => true]);
        $cached->provider = 'openai';
        $cached->save();
        $this->postJson($url, ['locale' => 'am'])->assertOk()->assertJsonPath('status', 'disabled')->assertJsonPath('text', null);
        $this->assertSame($cached->id, ContentTranslation::sole()->id);
        Queue::assertPushed(TranslateContent::class, 1);
        $this->assertDatabaseCount('ai_usage', 1);
        Http::assertNothingSent();
    }

    public function test_a_queued_job_with_a_foreign_grant_cannot_invoke_the_provider(): void
    {
        config(['ai.fake' => true]);
        $source = FixtureTranslations::seed()['A'];
        $action = app(ResolveTranslation::class);
        $scope = str_repeat('0', 64);
        $action->execute($source->id, 'am', null, $scope);
        $job = Queue::pushed(TranslateContent::class)->sole();
        $invalid = new TranslateContent($source->id, $job->translationId, $job->attempt, $scope, 'invalid');
        app()->call([$invalid, 'handle']);
        app()->call([$job, 'handle']);
        $this->assertDatabaseCount('ai_usage', 0);
        $this->assertDatabaseCount('content_translations', 0);
        $this->assertSame('ready', $action->execute($source->id, 'am', null, $scope, inline: true)['status']);
        Http::assertNothingSent();
    }

    public function test_the_structured_translation_preserves_the_city_rate_and_equation(): void
    {
        $sample = FixtureTranslations::seedLive();
        config(['ai.fake' => true]);
        $source = FixtureTranslations::seed()['A'];
        $source->original = $sample->original;
        $source->protected_terms = $sample->protected_terms;
        $source->save();
        $translation = 'በBahir Dar ለ5 ዓመታት ለ9ኛና 10ኛ ክፍል ሒሳብ አስተምሬያለሁ። የግል ትምህርት በሰዓት 350 ETB ነው። እንደ 2x + 3 = 9 ያሉ እኩልዮሾችን እንለማመዳለን።';
        $this->mock(AiProvider::class)->shouldReceive('respond')->once()->andReturnUsing(function (array $payload) use ($sample, $translation) {
            $this->assertFalse($payload['store']);
            $this->assertTrue($payload['text']['format']['strict']);
            $this->assertSame($sample->protected_terms, json_decode($payload['input'], true)['protected']);
            $this->assertArrayNotHasKey('tools', $payload);

            return ['output' => [['type' => 'message', 'role' => 'assistant', 'content' => [[
                'type' => 'output_text', 'text' => json_encode(['source' => 'en', 'target' => 'am', 'translation' => $translation]),
            ]]]]];
        });

        $result = app(ResolveTranslation::class)->execute($source->id, 'am', null, str_repeat('0', 64), inline: true);
        $this->assertSame('simulation', $result['provider']);
        $this->assertSame($translation, $result['text']);
        $this->assertSame($sample->original, $source->refresh()->original);
        Http::assertNothingSent();
    }
}
