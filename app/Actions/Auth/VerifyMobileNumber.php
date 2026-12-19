<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Models\User;
use SensitiveParameter;

final readonly class VerifyMobileNumber
{
    public function __construct(
        private ConsumeChallenge $consume,
        private AssignVerifiedMobile $assign,
    ) {}

    public function execute(int $challengeId, #[SensitiveParameter] string $flow, #[SensitiveParameter] string $code, ?string $googleIdentity = null): User
    {
        return $this->consume->execute($challengeId, $flow, $code,
            [ChallengePurpose::Registration, ChallengePurpose::Legacy],
            fn (AuthChallenge $challenge): User => $this->assign->execute($challenge, googleIdentity: $googleIdentity),
        );
    }
}
