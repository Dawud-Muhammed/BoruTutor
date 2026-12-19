<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\ChallengeCommand;
use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final readonly class ResendChallenge
{
    public function __construct(private IssueChallenge $issue) {}

    public function execute(?int $challengeId, ChallengePurpose $purpose, string $mobile, #[SensitiveParameter] string $flow, string $operationId): ?int
    {
        $command = new ChallengeCommand($purpose, $mobile, $flow, $operationId, ['resend', $challengeId]);

        return $this->issue->execute($command, static function (ChallengeCommand $command) use ($challengeId): ?AuthChallenge {
            $previous = AuthChallenge::lockForFlow($challengeId, $command->flowHash);
            if (! $previous || $previous->purpose !== $command->purpose || $previous->destination !== $command->mobile
                || $previous->consumed_at || ! $previous->isCurrentFor($previous->user)) {
                if ($command->purpose === ChallengePurpose::Recovery) {
                    return null;
                }

                throw ValidationException::withMessages(['code' => __('mobile.restart')]);
            }

            if ($previous->resends >= Config::integer('mobile.resend_limit')) {
                throw ValidationException::withMessages(['code' => __('mobile.limit')]);
            }

            $availableAt = $previous->created_at->addSeconds(Config::integer('mobile.resend_seconds'));
            if ($availableAt->isFuture()) {
                throw ValidationException::withMessages(['code' => __('mobile.cooldown', ['seconds' => ceil(now()->diffInSeconds($availableAt))])]);
            }

            return $previous;
        });
    }
}
