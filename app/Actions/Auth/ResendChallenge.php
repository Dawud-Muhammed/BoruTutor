<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\ChallengeCommand;
use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\Config;
use SensitiveParameter;

final readonly class ResendChallenge
{
    public function __construct(private IssueChallenge $issue) {}

    public function execute(?int $challengeId, ChallengePurpose $purpose, string $mobile, #[SensitiveParameter] string $flow, string $operationId): ?int
    {
        if ($purpose === ChallengePurpose::Invitation) {
            throw FieldMessages::failure('code', 'mobile.restart');
        }
        $command = new ChallengeCommand($purpose, $mobile, $flow, $operationId, ['resend', $challengeId]);

        return $this->issue->execute($command, static function (ChallengeCommand $command) use ($challengeId): ?AuthChallenge {
            $previous = AuthChallenge::lockForFlow($challengeId, $command->flowHash);
            if (! $previous || $previous->purpose !== $command->purpose || $previous->destination !== $command->mobile
                || $previous->consumed_at || ! $previous->isCurrentFor($previous->user)) {
                if ($command->purpose === ChallengePurpose::Recovery) {
                    return null;
                }

                throw FieldMessages::failure('code', 'mobile.restart');
            }

            if ($previous->resends >= Config::integer('mobile.resend_limit')) {
                throw FieldMessages::failure('code', 'mobile.limit');
            }

            $availableAt = $previous->created_at->addSeconds(Config::integer('mobile.resend_seconds'));
            if ($availableAt->isFuture()) {
                throw FieldMessages::failure('code', 'mobile.cooldown', ['seconds' => ceil(now()->diffInSeconds($availableAt))]);
            }

            return $previous;
        });
    }
}
