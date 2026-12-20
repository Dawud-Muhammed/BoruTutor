<?php

declare(strict_types=1);

namespace Tests\Feature\Assistant;

use App\Contracts\AiProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

abstract class AssistantCase extends TestCase
{
    use RefreshDatabase;

    protected string $locale;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.assistant' => true, 'ai.fake' => true, 'ai.demo' => true, 'ai.translation' => true, 'ai.retention_days' => 14]);
    }

    protected function script(mixed ...$steps): ScriptedProvider
    {
        $provider = new ScriptedProvider($steps);
        $this->app->instance(AiProvider::class, $provider);

        return $provider;
    }

    protected function viewer(?User $actor = null): string
    {
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $actor ? $this->actingAs($actor->refresh()) : $this->actingAsGuest();
        $page = $this->get(route('home'))->assertOk();
        $this->locale = $page->inertiaProps('locale');
        $scope = $page->inertiaProps('ai.scope');
        $this->withHeader('X-AI-Scope', $scope);

        return $scope;
    }

    protected function payload(string $message, ?string $conversation = null): array
    {
        return ['conversation' => $conversation, 'message' => $message, 'page' => '/', 'locale' => $this->locale, 'requestId' => (string) Str::uuid()];
    }

    protected function stream(string $message, ?string $conversation = null, array $overrides = []): array
    {
        $response = $this->postJson('/assistant/messages', $overrides + $this->payload($message, $conversation))->assertOk();
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $lines = explode("\n", trim($response->streamedContent()));
        $final = json_decode(array_pop($lines), true, flags: JSON_THROW_ON_ERROR);
        $text = '';
        foreach ($lines as $line) {
            $event = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('delta', $event['type']);
            $text .= $event['text'];
        }
        if ($final['type'] === 'done') {
            $this->assertSame($final['message']['text'], $text);
        } else {
            $this->assertSame('error', $final['type']);
            $this->assertSame('', $text, 'An unverified response escaped the safety boundary.');
        }

        return $final;
    }

    protected function completed(string $message, ?string $conversation = null, array $overrides = []): array
    {
        $result = $this->stream($message, $conversation, $overrides);
        $this->assertSame('done', $result['type'], $result['reason'] ?? '');
        $this->assertSame($this->locale, $result['message']['locale']);

        return $result;
    }
}
