<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\ChallengeCommand;
use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Models\User;
use App\Support\SecurityLog;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final readonly class RegisterMember
{
    public function __construct(
        private IssueChallenge $issue,
        private RevokeOtherSessions $revoke,
    ) {}

    public function execute(string $name, string $mobile, #[SensitiveParameter] string $password, #[SensitiveParameter] string $flow, string $operationId, ?string $googleIdentity = null): int
    {
        $command = new ChallengeCommand(ChallengePurpose::Registration, $mobile, $flow, $operationId, $googleIdentity ? [$name, $password, $googleIdentity] : [$name, $password]);

        $hash = Hash::make($password);

        return $this->issue->execute($command, function (ChallengeCommand $command) use ($name, $hash): User {
            $user = User::query()->where('mobile', $command->mobile)->lockForUpdate()->first();
            if ($user) {
                $this->reclaimPendingAccount($user);
            } else {
                $user = new User;
                $user->mobile = $command->mobile;
                $user->session_version = 0;
            }

            $user->name = $name;
            $user->password = $hash;
            $user->save();

            return $user;
        }) ?? throw ValidationException::withMessages(['mobile' => __('mobile.restart')]);
    }

    private function reclaimPendingAccount(User $user): void
    {
        if ($user->hasVerifiedMobile() || $user->suspended_at || $user->email !== null) {
            throw ValidationException::withMessages(['mobile' => __('mobile.unavailable')]);
        }

        $cooldown = Config::integer('mobile.resend_seconds');
        if (AuthChallenge::query()->where('user_id', $user->id)->where('purpose', ChallengePurpose::Registration)
            ->where('created_at', '>', now()->subSeconds($cooldown))->exists()) {
            throw ValidationException::withMessages(['mobile' => __('mobile.cooldown', ['seconds' => $cooldown])]);
        }

        $this->revoke->execute($user);
        $user->passkeys()->delete();
        $user->two_factor_secret = null;
        $user->two_factor_confirmed_at = null;
        $user->two_factor_recovery_codes = null;
        SecurityLog::record('registration.restarted', $user->id);
    }
}
