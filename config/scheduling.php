<?php

declare(strict_types=1);

$versions = explode(',', (string) env('BOOKING_CANCELLABLE_CONDITIONS', env('APP_ENV') === 'testing' ? '1' : ''));

return [
    // Only isolated fixtures supply an illustrative policy. Unconfigured paid reservations fail closed.
    'hold_minutes' => env('BOOKING_HOLD_MINUTES', env('APP_ENV') === 'testing' ? 60 : null),
    // Prose cannot grant automatic cancellation. Explicitly allow reviewed condition versions.
    'cancellable_conditions' => array_map('intval', array_filter($versions,
        static fn (string $value): bool => filter_var(trim($value), FILTER_VALIDATE_INT) > 0)),
];
