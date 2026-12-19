<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Laravel\Fortify\LoginRateLimiter;

final class MobileLoginLimiter extends LoginRateLimiter
{
    public static function key(Request $request): string
    {
        $input = $request->input('mobile');
        $mobile = is_string($input) ? MobileNumber::normalize($input) : null;

        return hash_hmac('sha256', $mobile.'|'.$request->ip(), config('app.key'));
    }

    // Fortify otherwise looks up the same user again to clear its failure counter.
    protected function throttleKey(Request $request): string
    {
        return self::key($request);
    }
}
