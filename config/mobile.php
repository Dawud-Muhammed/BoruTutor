<?php

declare(strict_types=1);

return [
    'invitation_minutes' => max(1, min(1440, (int) env('STAFF_INVITATION_MINUTES', 30))),
    'ttl_minutes' => (int) env('MOBILE_TTL_MINUTES', 10),
    'max_attempts' => (int) env('MOBILE_MAX_ATTEMPTS', 5),
    'resend_seconds' => (int) env('MOBILE_RESEND_SECONDS', 60),
    'resend_limit' => (int) env('MOBILE_RESEND_LIMIT', 3),
    'request_limit' => (int) env('MOBILE_REQUEST_LIMIT', 5),
    'grant_minutes' => (int) env('MOBILE_GRANT_MINUTES', 5),
];
