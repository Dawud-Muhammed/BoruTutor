<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\ChallengeCommand;
use App\Data\LegacyCredentials;
use App\Enums\ChallengePurpose;
use App\Support\Localization\FieldMessages;
use App\Support\SecurityLog;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final readonly class EnrollLegacyMember
{
    public function __construct(private IssueChallenge $issue, private ProveLegacyIdentity $prove, private Timebox $timebox) {}

    public function execute(#[SensitiveParameter] LegacyCredentials $credentials, string $mobile, #[SensitiveParameter] string $flow, string $operationId): int
    {
        $command = new ChallengeCommand(ChallengePurpose::Legacy, $mobile, $flow, $operationId, [
            $credentials->email, $credentials->password, $credentials->code, $credentials->backup,
        ]);

        try {
            // Consume a backup code only if the enrolment challenge also commits.
            return $this->timebox->call(fn () => $this->issue->execute($command, fn () => $this->prove->execute($credentials)), 300000)
                ?? throw FieldMessages::failure('mobile', 'mobile.restart');
        } catch (ValidationException $error) {
            SecurityLog::record('legacy.refused');
            throw $error;
        }
    }
}
