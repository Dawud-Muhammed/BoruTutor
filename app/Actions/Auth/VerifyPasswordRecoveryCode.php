<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Support\SecurityLog;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use SensitiveParameter;

final readonly class VerifyPasswordRecoveryCode
{
    public function __construct(private ConsumeChallenge $consume) {}

    public function execute(?int $challengeId, #[SensitiveParameter] string $flow, #[SensitiveParameter] string $code): string
    {
        return $this->consume->execute($challengeId, $flow, $code, [ChallengePurpose::Recovery],
            static function (AuthChallenge $challenge): string {
                $grant = Str::random(64);
                $challenge->grant_hash = hash('sha256', $grant);
                $challenge->grant_expires_at = now()->addMinutes(Config::integer('mobile.grant_minutes'));
                $challenge->save();
                SecurityLog::record('recovery.verified', $challenge->user_id);

                return $grant;
            });
    }
}
