<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SecurityLog
{
    public static function record(string $event, ?int $userId = null, ?string $requestId = null): void
    {
        DB::table('security_events')->insert([
            'event' => $event,
            'user_id' => $userId,
            'request_id' => $requestId ?? request()->attributes->get('request_id') ?? Str::uuid()->toString(),
            'created_at' => now(),
        ]);
    }
}
