<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Contracts\AiProvider;
use App\Exceptions\AiFailure;
use App\Services\Translation\FixtureTranslations;
use Closure;
use Illuminate\Support\Facades\Cache;

final class Simulation implements AiProvider
{
    public function respond(array $payload, ?Closure $onDelta = null, ?ProviderTrace $trace = null): array
    {
        if (! config('ai.fake') || ! (app()->environment('testing') || (app()->isLocal() && config('ai.demo')))) {
            throw new AiFailure('unavailable');
        }
        if (($payload['text']['format']['type'] ?? '') === 'json_schema') {
            return FixtureTranslations::respond($payload);
        }
        $input = $payload['input'];
        $last = is_array($input) ? end($input) : null;
        $message = mb_strtolower((string) ($last['content'] ?? ''));
        if (str_contains($message, 'simulate failure') && Cache::add('ai-simulation:'.session()->getId(), true, 120)) {
            throw new AiFailure('unavailable');
        }
        $usage = ['input_tokens' => 12, 'output_tokens' => 9];
        $appearance = match ($message) {
            'simulate larger text' => 'larger',
            'simulate high contrast' => 'contrast',
            'simulate reduced motion' => 'reducedMotion',
            'simulate defaults' => 'resetPreferences',
            default => str_contains($message, 'dark mode') ? 'dark' : null,
        };
        $name = match (true) {
            $appearance !== null => 'prepare_appearance',
            str_contains($message, 'navigation') => 'navigation',
            default => null,
        };
        if ($name) {
            return ['usage' => $usage, 'output' => [[
                'type' => 'function_call', 'call_id' => 'call_fixture', 'name' => $name,
                'arguments' => $name === 'navigation' ? '{}' : json_encode(['appearance' => $appearance], JSON_THROW_ON_ERROR),
            ]]];
        }
        $locale = substr($payload['instructions'], 8, 2);
        $text = __('ai.aiSample', [], $locale);
        if ($onDelta) {
            foreach (mb_str_split($text, 6) as $delta) {
                if (str_contains($message, 'slow reply')) {
                    usleep(150000);
                }
                $onDelta($delta);
            }
        }

        return ['usage' => $usage, 'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $text]]]]];
    }
}
