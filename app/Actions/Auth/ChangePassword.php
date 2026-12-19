<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final readonly class ChangePassword
{
    public function __construct(private RevokeOtherSessions $revoke, private InvalidateChallenges $invalidate) {}

    public function execute(User $actor, #[\SensitiveParameter] string $password, string $sessionId): User
    {
        $hash = Hash::make($password);

        return DB::transaction(function () use ($actor, $hash, $sessionId): User {
            $user = $actor->lockForAccountChange();
            $user->password = $hash;
            $user->save();
            $this->invalidate->execute($user);
            $this->revoke->execute($user, $sessionId);
            SecurityLog::record('password.changed', $user->id);

            return $user;
        });
    }
}
