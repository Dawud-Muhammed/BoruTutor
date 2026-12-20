<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\ChallengeCommand;
use App\Enums\ChallengePurpose;
use App\Models\User;
use SensitiveParameter;

final readonly class RequestPasswordRecovery
{
    public function __construct(private IssueChallenge $issue) {}

    public function execute(string $mobile, #[SensitiveParameter] string $flow, string $operationId): ?int
    {
        $command = new ChallengeCommand(ChallengePurpose::Recovery, $mobile, $flow, $operationId);

        return $this->issue->execute($command, static function (ChallengeCommand $command): ?User {
            $user = User::query()->where('mobile', $command->mobile)->lockForUpdate()->first();

            return $user?->isEligible() && (! $user->isPrivileged() || $user->privilegedReady()) ? $user : null;
        });
    }
}
