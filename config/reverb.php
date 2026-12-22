<?php

declare(strict_types=1);

$origins = array_filter(array_map('trim', explode(',', (string) env('REVERB_ALLOWED_ORIGINS', 'localhost'))),
    static fn (string $origin): bool => preg_match('/^[a-z0-9.-]+$/iD', $origin) === 1);

return [
    'default' => 'reverb',
    'servers' => [
        'reverb' => [
            'host' => env('REVERB_SERVER_HOST', '127.0.0.1'),
            'port' => (int) env('REVERB_SERVER_PORT', 8087),
            'path' => '',
            'hostname' => env('REVERB_HOST'),
            'options' => ['tls' => []],
            'max_request_size' => 10000,
            'scaling' => ['enabled' => false],
            'pulse_ingest_interval' => 15, 'telescope_ingest_interval' => 15,
        ],
    ],
    'apps' => [
        'provider' => 'config',
        'apps' => [[
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => ['host' => env('REVERB_HOST'), 'port' => (int) env('REVERB_PORT', 443),
                'scheme' => env('REVERB_SCHEME', 'https'), 'useTLS' => env('REVERB_SCHEME', 'https') === 'https'],
            'allowed_origins' => array_values($origins),
            'ping_interval' => 60, 'activity_timeout' => 30,
            'max_connections' => null, 'max_message_size' => 4096, 'max_channels_per_connection' => 8,
            'accept_client_events_from' => 'none',
            'rate_limiting' => ['enabled' => true, 'max_attempts' => 120, 'decay_seconds' => 60, 'terminate_on_limit' => true],
        ]],
    ],
];
