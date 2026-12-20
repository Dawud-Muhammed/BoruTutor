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
        $topic = match (true) {
            preg_match('/photo|avatar|picture|ፎቶ|ስእሊ|suuraa|sawir|mabla/u', $message) === 1 => 'photo',
            preg_match('/calendar|ቀን አቆጣጠር|ዘመን አቆጣጠር|ኣቆጻጽራ|lakkoofsa|kalandar|ayroh/u', $message) === 1 => 'calendar',
            preg_match('/notification|inbox|ማሳወቂያ|መፍለጢ|beeksis|ogeysiis|kassiisi/u', $message) === 1 => 'notifications',
            preg_match('/learning support|accommodation|የትምህርት ድጋፍ|ደገፍ ትምህርቲ|deeggarsa|taageerada|barittoh cato/u', $message) === 1 => 'accommodations',
            default => null,
        };
        if ($appearance !== null) {
            return $this->call($usage, 'prepare_appearance', ['appearance' => $appearance]);
        }
        if ($topic !== null) {
            return $this->call($usage, 'help', ['topic' => $topic]);
        }
        if (str_contains($message, 'navigation') || ($last['call_id'] ?? null) === 'fixture_help') {
            return $this->call($usage, 'navigation', []);
        }
        $locale = substr($payload['instructions'], 8, 2);
        $text = __('ai.aiSample', [], $locale);
        foreach ($input as $item) {
            if (($item['type'] ?? null) === 'function_call_output' && $item['call_id'] === 'fixture_help') {
                $text = json_decode($item['output'], true, flags: JSON_THROW_ON_ERROR)['guide'];
            }
        }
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

    /** @param array<string, int> $usage
     * @param  array<string, string>  $arguments
     * @return array<string, mixed>
     */
    private function call(array $usage, string $name, array $arguments): array
    {
        return ['usage' => $usage, 'output' => [[
            'type' => 'function_call', 'call_id' => 'fixture_'.$name, 'name' => $name,
            'arguments' => json_encode((object) $arguments, JSON_THROW_ON_ERROR),
        ]]];
    }
}
