<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$key = env('OPENAI_API_KEY');
if (env('APP_ENV') === 'local' && env('AI_LOCAL_DEVELOPER') === true && env('AI_FAKE', false) === false) {
    // An inherited shell value must never redirect local costs to another project.
    try {
        $private = Dotenv::createArrayBacked(base_path())->load()['OPENAI_API_KEY'] ?? null;
        if (! is_string($key) || ! is_string($private) || ! hash_equals($private, $key)) {
            $key = null;
        }
    } catch (Throwable) {
        $key = null;
    }
}

return [
    'assistant' => env('AI_ASSISTANT_ENABLED', false),
    'translation' => env('AI_TRANSLATION_ENABLED', false),
    'demo' => env('AI_DEMO_ENABLED', false),
    'fake' => env('AI_FAKE', false),
    'developer' => env('AI_LOCAL_DEVELOPER', false),
    'live_tests' => env('AI_LIVE_TESTS_ENABLED', false),
    'key' => $key,
    'models' => [
        'assistant' => env('OPENAI_MODEL'),
        'translation' => env('OPENAI_TRANSLATION_MODEL') ?: env('OPENAI_MODEL'),
    ],
    'privacy' => [
        'assistant' => env('AI_ASSISTANT_PRIVACY_APPROVED', false),
        'translation' => env('AI_TRANSLATION_PRIVACY_APPROVED', false),
    ],
    'max_input_tokens' => (int) env('AI_MAX_INPUT_TOKENS', 16000),
    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 700),
    'max_tool_calls' => (int) env('AI_MAX_TOOL_CALLS', 3),
    'retention_days' => max(1, (int) env('AI_RETENTION_DAYS', 14)),
    'guest_limit' => ['assistant' => (int) env('AI_GUEST_LIMIT', 12), 'translation' => (int) env('AI_TRANSLATION_GUEST_LIMIT', 36)],
    'limits' => [
        'assistant' => (int) env('AI_USAGE_LIMIT', 50),
        'translation' => (int) env('AI_TRANSLATION_USAGE_LIMIT', 80),
    ],
    'application_limit' => (int) env('AI_DAILY_REQUEST_LIMIT', 500),
    // Standard short-context prices in USD per million. The default cache lifetime is 30 minutes.
    'input_rate' => (float) env('AI_INPUT_USD_PER_MILLION', 0),
    'output_rate' => (float) env('AI_OUTPUT_USD_PER_MILLION', 0),
    'cached_rate' => (float) env('AI_CACHED_USD_PER_MILLION', 0),
    'write_rate' => (float) env('AI_CACHE_WRITE_USD_PER_MILLION', 0),
    'budget' => [
        'assistant' => (int) env('AI_ASSISTANT_DAILY_CENTS', 50),
        'translation' => (int) env('AI_TRANSLATION_DAILY_CENTS', 50),
    ],
    'live_test_cents' => (int) env('AI_LIVE_TEST_CENTS', 10),
];
