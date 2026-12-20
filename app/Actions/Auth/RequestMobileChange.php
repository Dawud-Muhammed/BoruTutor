<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\ChallengeCommand;
use App\Enums\ChallengePurpose;
use App\Models\User;
use App\Support\Localization\FieldMessages;
use SensitiveParameter;

final readonly class RequestMobileChange
{
    public function __construct(private IssueChallenge $issue) {}

    public function execute(User $user, string $mobile, #[SensitiveParameter] string $flow, string $operationId): int
    {
        $command = new ChallengeCommand(ChallengePurpose::Change, $mobile, $flow, $operationId, [$user->id, $user->session_version]);

        return $this->issue->execute($command, $user->lockForAccountChange(...)) ?? throw FieldMessages::failure('mobile', 'mobile.restart');
    }
}
