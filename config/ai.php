<?php

declare(strict_types=1);

return [
    'assistant' => env('AI_ASSISTANT_ENABLED', false),
    'translation' => env('AI_TRANSLATION_ENABLED', false),
    'demo' => env('AI_DEMO_ENABLED', false),
    'fake' => env('AI_FAKE', false),
    'live_tests' => env('AI_LIVE_TESTS_ENABLED', false),
    'key' => env('OPENAI_API_KEY'),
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
    // Set conservative upper bounds for all configured models in USD per million tokens.
    'input_rate' => (float) env('AI_INPUT_USD_PER_MILLION', 0),
    'output_rate' => (float) env('AI_OUTPUT_USD_PER_MILLION', 0),
    'budget' => [
        'assistant' => (int) env('AI_ASSISTANT_DAILY_CENTS', 50),
        'translation' => (int) env('AI_TRANSLATION_DAILY_CENTS', 50),
    ],
    'live_test_cents' => (int) env('AI_LIVE_TEST_CENTS', 10),
];
