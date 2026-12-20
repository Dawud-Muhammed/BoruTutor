<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Support\Localization\FieldMessages;
use App\Support\SecurityLog;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final class ConsumeChallenge
{
    /**
     * @template T of User|string
     *
     * @param  non-empty-list<ChallengePurpose>  $purposes
     * @param  Closure(AuthChallenge): T  $complete
     * @return T
     */
    public function execute(
        ?int $challengeId,
        #[SensitiveParameter] string $flow,
        #[SensitiveParameter] string $code,
        array $purposes,
        Closure $complete,
        ?User $actor = null,
    ): User|string {
        $result = DB::transaction(function () use ($challengeId, $flow, $code, $purposes, $complete, $actor) {
            $challenge = AuthChallenge::lockForFlow($challengeId, hash('sha256', $flow));
            $refusal = $challenge ? $this->check($challenge, $purposes, $actor, $code) : 'mobile.restart';
            if ($refusal !== null) {
                SecurityLog::record('verification.refused', $challenge?->user_id);
                $message = (in_array(ChallengePurpose::Recovery, $purposes, true) || in_array(ChallengePurpose::Invitation, $purposes, true)) ? 'mobile.recovery' : $refusal;

                return FieldMessages::failure('code', $message);
            }

            $challenge->consumed_at = now();
            $challenge->save();
            SmsOutbox::discardPending([$challenge->id]);

            return $complete($challenge);
        });

        // A denial must commit its failed attempt before Laravel renders the error.
        if ($result instanceof ValidationException) {
            throw $result;
        }

        return $result;
    }

    /**
     * @param  non-empty-list<ChallengePurpose>  $purposes
     */
    private function check(AuthChallenge $challenge, array $purposes, ?User $actor, #[SensitiveParameter] string $code): ?string
    {
        if (! in_array($challenge->purpose, $purposes, true) || $challenge->consumed_at
            || ! $challenge->isCurrentFor($challenge->user)) {
            return 'mobile.restart';
        }

        if ($challenge->purpose === ChallengePurpose::Change
            && (! $actor || $actor->session_version !== $challenge->session_version || ! $actor->can('manage', $challenge->user))) {
            return 'mobile.restart';
        }

        if (! $challenge->expires_at->isFuture()) {
            return 'mobile.expired';
        }
        if ($challenge->attempts >= $challenge->max_attempts) {
            return 'mobile.exhausted';
        }

        if (! hash_equals($challenge->code_hash, $challenge->hashCode($code))) {
            $challenge->increment('attempts');
            if ($challenge->attempts === $challenge->max_attempts) {
                SmsOutbox::discardPending([$challenge->id]);

                return 'mobile.exhausted';
            }

            return 'mobile.incorrect';
        }

        return null;
    }
}
