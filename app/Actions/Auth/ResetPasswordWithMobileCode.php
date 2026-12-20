<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Support\Localization\FieldMessages;
use App\Support\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

final readonly class ResetPasswordWithMobileCode
{
    public function __construct(
        private InvalidateChallenges $invalidate,
        private RevokeOtherSessions $revoke,
    ) {}

    public function execute(int $challengeId, #[SensitiveParameter] string $flow, #[SensitiveParameter] string $grant, #[SensitiveParameter] string $password, #[SensitiveParameter] ?string $backup = null): void
    {
        $hash = Hash::make($password);

        DB::transaction(function () use ($challengeId, $flow, $grant, $hash, $backup): void {
            $challenge = AuthChallenge::lockForFlow($challengeId, hash('sha256', $flow));
            if (! $challenge || $challenge->purpose !== ChallengePurpose::Recovery
                || ! $challenge->consumed_at || ! $challenge->grant_expires_at?->isFuture()
                || ! $challenge->grant_hash || ! hash_equals($challenge->grant_hash, hash('sha256', $grant))
                || ! $challenge->isCurrentFor($challenge->user)) {
                throw FieldMessages::failure('password', 'mobile.restart');
            }

            $user = $challenge->user;
            if ($user->isPrivileged()) {
                if (! $backup || ! in_array($backup, $user->recoveryCodes(), true)) {
                    throw FieldMessages::failure('recovery_code', 'The provided two factor recovery code was invalid.');
                }
                $user->replaceRecoveryCode($backup);
            }
            $user->password = $hash;
            $user->save();
            $this->invalidate->execute($user);
            $this->revoke->execute($user);
            SecurityLog::record('recovery.completed', $user->id);
        });
    }
}
