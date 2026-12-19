<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\AuthChallenge;
use App\Support\SecurityLog;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final readonly class CancelChallenge
{
    public function __construct(private InvalidateChallenges $invalidate) {}

    public function execute(?int $challengeId, #[SensitiveParameter] string $flow): void
    {
        DB::transaction(function () use ($challengeId, $flow): void {
            $challenge = AuthChallenge::lockForFlow($challengeId, hash('sha256', $flow));
            if (! $challenge || $challenge->invalidated_at || ($challenge->consumed_at && ! $challenge->grant_hash)) {
                return;
            }

            $this->invalidate->execute($challenge->user, $challenge->purpose);
            SecurityLog::record($challenge->purpose->value.'.cancelled', $challenge->user_id);
        });
    }
}
