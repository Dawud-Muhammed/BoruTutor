<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\SecurityLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RevokeOtherSessions
{
    public function execute(User $user, ?string $exceptSessionId = null): void
    {
        DB::transaction(function () use ($user, $exceptSessionId): void {
            $token = Str::random(60);
            $updated = User::whereKey($user->id)->whereNull('suspended_at')
                ->where('session_version', $user->session_version)
                ->increment('session_version', 1, ['remember_token' => $token]);
            if (! $updated) {
                throw new AuthorizationException;
            }
            $user->setRememberToken($token);
            $user->session_version++;
            $user->syncOriginalAttributes(['session_version', 'remember_token']);
            DB::table('sessions')->where('user_id', $user->id)
                ->when($exceptSessionId, fn ($query) => $query->where('id', '<>', $exceptSessionId))->delete();
            SecurityLog::record('sessions.revoked', $user->id);
        });
    }
}
