<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Models\User;
use App\Support\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final readonly class AssignVerifiedMobile
{
    public function __construct(
        private InvalidateChallenges $invalidate,
        private RevokeOtherSessions $revoke,
    ) {}

    public function execute(AuthChallenge $challenge, #[SensitiveParameter] ?string $sessionId = null, ?string $googleIdentity = null): User
    {
        $user = $challenge->user;
        if (! $challenge->consumed_at || ! $challenge->isCurrentFor($user) || $challenge->purpose === ChallengePurpose::Recovery) {
            throw ValidationException::withMessages(['code' => __('mobile.restart')]);
        }

        if ($challenge->purpose !== ChallengePurpose::Registration) {
            $this->releasePendingNumber($challenge->destination);
        }

        $user->mobile = $challenge->destination;
        $user->mobile_verified_at = now();
        if ($challenge->purpose === ChallengePurpose::Registration && $googleIdentity !== null) {
            $user->google_id_hash = $googleIdentity;
            SecurityLog::record('google.connected', $user->id);
        }
        try {
            $user->save();
        } catch (UniqueConstraintViolationException $error) {
            if (str_contains($error->getMessage(), 'users_google_identity_unique')) {
                throw ValidationException::withMessages(['code' => __('google.conflict')]);
            }
            throw ValidationException::withMessages(['code' => __('mobile.unavailable')]);
        }

        $this->invalidate->execute($user);
        $this->revoke->execute($user, $sessionId);
        SecurityLog::record($challenge->purpose->value.'.verified', $user->id);

        return $user;
    }

    private function releasePendingNumber(string $destination): void
    {
        // A never-verified signup cannot indefinitely reserve a number owned by another member.
        $pending = User::query()->where('mobile', $destination)->whereNull('mobile_verified_at')
            ->whereNull('email')->whereNull('suspended_at')->lockForUpdate()->first();

        if ($pending) {
            $pending->mobile = null;
            $pending->save();
            $this->invalidate->execute($pending);
            $this->revoke->execute($pending);
            SecurityLog::record('registration.displaced', $pending->id);
        }
    }
}
