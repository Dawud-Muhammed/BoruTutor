<?php

declare(strict_types=1);

use App\Http\Middleware\ProtectSmsCatcher;

$password = env('SMS_CATCHER_PASSWORD');
$inbox = env('SMS_CATCHER_INBOX', 'local');
$validInbox = is_string($inbox) && preg_match('/\A[a-zA-Z0-9_-]{1,48}\z/', $inbox);

return [
    'enabled' => env('APP_ENV') === 'local'
        && env('SMS_CATCHER_ENABLED', false) === true
        && $validInbox && is_string($password) && strlen($password) >= 24,
    'password_digest' => is_string($password) ? hash('sha256', $password) : null,
    'route' => [
        'prefix' => 'sms-catcher',
        'middleware' => [ProtectSmsCatcher::class, 'web'],
    ],
    'storage_path' => storage_path('app/sms-catcher/'.($validInbox ? $inbox : 'local').'/messages.enc'),
];
