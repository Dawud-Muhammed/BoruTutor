<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\User;
use App\Services\Access\MemberActivities;
use Illuminate\Http\Request;

final class AiScope
{
    public static function owner(Request $request): string
    {
        return self::forActor($request->user(), $request->session()->getId());
    }

    public static function forActor(?User $actor, string $sessionId = ''): string
    {
        $identity = $actor ? "member:{$actor->id}:{$actor->session_version}".app(MemberActivities::class)->context($actor) : 'guest:'.$sessionId;

        return ($actor ? '1' : '0').substr(hash_hmac('sha256', $identity, config('app.key')), 1);
    }

    public static function usage(?User $actor, string $owner): string
    {
        // Rotating the authorization scope cannot replenish an account's daily budget.
        return $actor ? '1'.substr(hash_hmac('sha256', 'usage:'.$actor->id, config('app.key')), 1) : $owner;
    }

    public static function check(Request $request): string
    {
        $owner = self::owner($request);
        abort_unless(hash_equals($owner, (string) $request->header('X-AI-Scope')), 409);

        return $owner;
    }
}
