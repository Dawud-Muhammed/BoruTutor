<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\SecurityLog;
use Illuminate\Support\Facades\DB;

final readonly class DisconnectGoogleAccount
{
    public function __construct(private RevokeOtherSessions $revoke) {}

    public function execute(User $actor, #[\SensitiveParameter] string $sessionId): User
    {
        return DB::transaction(function () use ($actor, $sessionId): User {
            $user = $actor->lockForAccountChange();
            if ($user->google_id_hash !== null) {
                $user->google_id_hash = null;
                $user->save();
                $this->revoke->execute($user, $sessionId);
                SecurityLog::record('google.disconnected', $user->id);
            }

            return $user;
        });
    }
}
