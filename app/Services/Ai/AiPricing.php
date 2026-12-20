<?php

declare(strict_types=1);

namespace App\Services\Ai;

final class AiPricing
{
    public static function configured(string $feature): bool
    {
        // This release has one reviewed model and price schedule. Never apply it to an unknown model.
        return config("ai.models.$feature") === 'gpt-6-luna'
            && config('ai.input_rate') === 0.10 && config('ai.cached_rate') === 0.01
            && config('ai.write_rate') === 0.125 && config('ai.output_rate') === 0.50
            && config('ai.max_input_tokens') >= 1024 && config('ai.max_input_tokens') <= 32000
            && config('ai.max_output_tokens') >= 16 && config('ai.max_output_tokens') <= 4096;
    }

    public static function reserve(): int
    {
        $highest = max(config('ai.input_rate'), config('ai.cached_rate'), config('ai.write_rate'));

        return config('ai.fake') ? 0 : (int) ceil(config('ai.max_input_tokens') * $highest + config('ai.max_output_tokens') * config('ai.output_rate'));
    }

    /** @param array<string,mixed> $usage
     * @return array<string,int>
     */
    public static function charge(array $usage): array
    {
        $input = $usage['input_tokens'] ?? null;
        $output = $usage['output_tokens'] ?? null;
        $cached = $usage['input_tokens_details']['cached_tokens'] ?? 0;
        $write = $usage['input_tokens_details']['cache_write_tokens'] ?? 0;
        $reasoning = $usage['output_tokens_details']['reasoning_tokens'] ?? 0;
        foreach ([$input, $output, $cached, $write, $reasoning] as $count) {
            if (! is_int($count) || $count < 0 || $count > 10000000) {
                return [];
            }
        }
        if ($cached + $write > $input || $reasoning > $output || $input + $output === 0) {
            return [];
        }
        // Cache reads and writes replace ordinary input. Reasoning is already in output.
        $ordinary = $input - $cached - $write;
        $rate = config('ai.input_rate');
        if (! isset($usage['input_tokens_details']['cache_write_tokens'])) {
            $rate = max($rate, config('ai.write_rate'));
        }
        $cost = $ordinary * $rate + $cached * config('ai.cached_rate') + $write * config('ai.write_rate') + $output * config('ai.output_rate');

        return [
            'input_tokens' => $input, 'output_tokens' => $output, 'cached_tokens' => $cached,
            'write_tokens' => $write, 'reasoning_tokens' => $reasoning, 'cost_micros' => config('ai.fake') ? 0 : (int) ceil($cost),
        ];
    }
}
