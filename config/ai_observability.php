<?php
declare(strict_types=1);

/**
 * AiObservability Plugin Configuration
 *
 * Host applications copy settings into `config/ai_observability.php` and load via
 * `Configure::load('ai_observability')`. Keys are read as `Configure::read('AiObservability.*')`.
 */
return [
    'AiObservability' => [
        'enabled' => (bool)env('AI_OBSERVABILITY_ENABLED', env('debug', false) !== false),
        'debug' => (bool)env('AI_OBSERVABILITY_DEBUG', false),
        'recording_mode' => env('AI_OBSERVABILITY_RECORDING_MODE', 'sync'),
        'ui' => [
            'path' => env('AI_OBSERVABILITY_PATH', 'ai-observability'),
        ],
        'assets' => [
            'path' => env('AI_OBSERVABILITY_ASSETS_PATH', 'ai-observability-frontend'),
            'dir' => env('AI_OBSERVABILITY_ASSETS_DIR', null),
        ],
        'queue' => [
            'connection' => env('AI_OBSERVABILITY_QUEUE_CONNECTION', null),
            'name' => env('AI_OBSERVABILITY_QUEUE', 'default'),
            'max_payload_bytes' => (int)env('AI_OBSERVABILITY_QUEUE_MAX_PAYLOAD_BYTES', 180_000),
        ],
        'capture' => [
            'prompts' => true,
            'responses' => true,
            'tool_arguments' => true,
            'tool_results' => true,
            'embeddings' => false,
            'stack_traces' => false,
        ],
        'payloads' => [
            'max_bytes' => 100_000,
        ],
        'redaction' => [
            'replacement' => '[REDACTED]',
            'keys' => [
                'authorization',
                'api_key',
                'apikey',
                'access_token',
                'refresh_token',
                'password',
                'secret',
                'client_secret',
                'cookie',
                'set-cookie',
                'private_key',
            ],
            'paths' => [],
        ],
        'sampling' => [
            'rate' => (float)env('AI_OBSERVABILITY_SAMPLE_RATE', 1.0),
            'always_record_failures' => true,
            'always_record_slow_traces_ms' => 10_000,
            'max_buffered_events' => 100,
        ],
        'retention' => [
            'days' => (int)env('AI_OBSERVABILITY_RETENTION_DAYS', 14),
        ],
        'recovery' => [
            'stale_after_minutes' => (int)env('AI_OBSERVABILITY_STALE_AFTER_MINUTES', 15),
        ],
        /*
         * Prices are estimates per one million tokens. Unknown prices must remain
         * null so unpriced usage is never presented as free usage.
         *
         * Optional peak windows (e.g. provider peak hours on weekdays): when
         * usage falls inside a window, `peak_*_per_million` rates apply with
         * fallback to the base rates. Without a `peak` section, base rates
         * always apply. Days use ISO-8601 numbers (1 = Monday .. 7 = Sunday);
         * windows with end <= start span midnight.
         *
         * 'peak' => [
         *     'timezone' => 'UTC',
         *     'windows' => [
         *         ['days' => [1, 2, 3, 4, 5], 'start' => '01:00', 'end' => '04:00'],
         *         ['days' => [1, 2, 3, 4, 5], 'start' => '06:00', 'end' => '10:00'],
         *     ],
         * ],
         */
        'pricing' => [
            '_meta' => [
                'version' => null,
                'effective_date' => null,
            ],
        ],
        'dashboard' => [
            'max_spans_per_trace' => 1_000,
            'max_events_per_trace' => 1_000,
            'max_filter_options' => 100,
        ],
    ],
];
