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
        if (is_string($input) && str_starts_with($payload['instructions'], 'Copyedit the selected tutoring')) {
            $text = mb_ucfirst(trim(preg_replace('/\h+/u', ' ', $input) ?? ''));
            if (preg_match('/^Copyedit the selected tutoring (bio|request|proposal)\b/', $payload['instructions']) && ! preg_match('/[.?!።፧]$/u', $text)) {
                $text .= preg_match('/\p{Ethiopic}/u', $text) ? '።' : '.';
            }

            return [
                'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $text]]]],
                'usage' => ['input_tokens' => 12, 'output_tokens' => 9],
            ];
        }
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
        $locale = substr($payload['instructions'], 8, 2);
        $topic = match (true) {
            preg_match('/photo|avatar|picture|ፎቶ|ስእሊ|suuraa|sawir|mabla/u', $message) === 1 => 'photo',
            preg_match('/calendar|ቀን አቆጣጠር|ዘመን አቆጣጠር|ኣቆጻጽራ|lakkoofsa|kalandar|ayroh/u', $message) === 1 => 'calendar',
            preg_match('/notification|inbox|ማሳወቂያ|መፍለጢ|beeksis|ogeysiis|kassiisi/u', $message) === 1 => 'notifications',
            preg_match('/learning support|accommodation|የትምህርት ድጋፍ|ደገፍ ትምህርቲ|deeggarsa|taageerada|barittoh cato/u', $message) === 1 => 'accommodations',
            default => $this->siteTopic($message),
        };
        if ($appearance !== null && $topic !== 'ownerContent') {
            return $this->call($usage, 'prepare_appearance', ['appearance' => $appearance]);
        }
        if ($topic !== null) {
            return $this->call($usage, 'help', ['topic' => $topic]);
        }
        if (str_contains($message, 'navigation') || ($last['call_id'] ?? null) === 'fixture_help') {
            return $this->call($usage, 'navigation', []);
        }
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

    private function siteTopic(string $message): ?string
    {
        return match (true) {
            preg_match('/commission|financial policy/', $message) === 1 => 'ownerCommission',
            preg_match('/publish|restore|draft|public content|edit.*page|branding|\blogo\b|favicon|hero artwork|edit.*headline|(?:missing|outdated|stale|review) translation|translat.*field|ይፋዊ ይዘት|የድረ ገጽ አርማ|ህዝባዊ ትሕዝቶ|qabiyyee uummataa|nuxurka dadweynaha|ayyunta addatino|astaanta mareegta|web saaytih astá|eenymmeessa marsariitii|የድረ ገጽ መለያ|መለለዪ መርበብ/u', $message) === 1 => 'ownerContent',
            preg_match('/what is borututor|about borututor/', $message) === 1 => 'about',
            preg_match('/register|create an account|sign up/', $message) === 1 => 'faqAccount',
            str_contains($message, 'guardian') => 'faqGuardian',
            str_contains($message, 'language') => 'faqLanguages',
            preg_match('/appearance|accessibility/', $message) === 1 => 'faqAccess',
            str_contains($message, 'find work') => 'work',
            preg_match('/courses?|books/', $message) === 1 => 'courses',
            str_contains($message, 'volunteer') => 'volunteer',
            preg_match('/who teaches|where can i learn/', $message) === 1 => 'publicTutors',
            preg_match('/tutoring methods|online|in.person/', $message) === 1 => 'methods',
            preg_match('/find.*tutor|book.*tutor|hire|payment|marketplace|tutor search/', $message) === 1 => 'faqAvailability',
            preg_match('/find help|contact|support team/', $message) === 1 => 'help',
            default => null,
        };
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
