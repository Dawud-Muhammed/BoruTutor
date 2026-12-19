<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Models\User;
use SensitiveParameter;

final readonly class ConfirmMobileChange
{
    public function __construct(
        private ConsumeChallenge $consume,
        private AssignVerifiedMobile $assign,
    ) {}

    public function execute(User $user, int $challengeId, #[SensitiveParameter] string $flow, #[SensitiveParameter] string $code, #[SensitiveParameter] string $sessionId): User
    {
        return $this->consume->execute($challengeId, $flow, $code, [ChallengePurpose::Change],
            fn (AuthChallenge $challenge): User => $this->assign->execute($challenge, $sessionId),
            $user,
        );
    }
}
