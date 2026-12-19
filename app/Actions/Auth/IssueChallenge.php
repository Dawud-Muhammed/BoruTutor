<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\ChallengeCommand;
use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Models\User;
use App\Support\SecurityLog;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class IssueChallenge
{
    public function __construct(
        private InvalidateChallenges $invalidate,
        private QueueChallengeSms $queue,
    ) {}

    /**
     * The resolver locks the member, returns a locked challenge for a resend,
     * or returns null for a neutral recovery response.
     *
     * @param  Closure(ChallengeCommand): (User|AuthChallenge|null)  $resolve
     */
    public function execute(ChallengeCommand $command, Closure $resolve): ?int
    {
        try {
            return DB::transaction(function () use ($command, $resolve): ?int {
                $inserted = DB::table('auth_commands')->insertOrIgnore([
                    'operation_id' => $command->operationId,
                    'fingerprint' => $command->fingerprint,
                    'created_at' => now(),
                ]);

                if (! $inserted) {
                    $previous = DB::table('auth_commands')->where('operation_id', $command->operationId)->first();
                    if (! $previous || ! hash_equals($previous->fingerprint, $command->fingerprint)) {
                        throw ValidationException::withMessages(['operation_id' => __('mobile.conflict')]);
                    }

                    return $previous->challenge_id;
                }

                $resolved = $resolve($command);
                if (! $resolved) {
                    SecurityLog::record('recovery.requested');

                    return null;
                }

                $user = $resolved instanceof AuthChallenge ? $resolved->user : $resolved;
                $resends = $resolved instanceof AuthChallenge ? $resolved->resends + 1 : 0;
                $id = $this->issue($command, $user, $resends);
                DB::table('auth_commands')->where('operation_id', $command->operationId)->update(['challenge_id' => $id]);

                return $id;
            });
        } catch (UniqueConstraintViolationException $error) {
            if (! str_contains($error->getMessage(), 'users_mobile_unique')) {
                throw $error;
            }
            throw ValidationException::withMessages(['mobile' => __('mobile.unavailable')]);
        }
    }

    private function issue(ChallengeCommand $command, User $user, int $resends): int
    {
        $challenge = new AuthChallenge;
        $challenge->forceFill([
            'user_id' => $user->id,
            'session_version' => $user->session_version,
            'destination' => $command->mobile,
            'purpose' => $command->purpose,
            'flow_hash' => $command->flowHash,
            'expires_at' => now()->addMinutes(Config::integer('mobile.ttl_minutes')),
            'max_attempts' => Config::integer('mobile.max_attempts'),
            'attempts' => 0,
            'resends' => $resends,
        ]);

        if (! $challenge->isCurrentFor($user)) {
            throw ValidationException::withMessages(['mobile' => __('mobile.unavailable')]);
        }

        if (in_array($command->purpose, [ChallengePurpose::Change, ChallengePurpose::Legacy], true)
            && User::where('mobile', $command->mobile)->whereNotNull('mobile_verified_at')->exists()) {
            throw ValidationException::withMessages(['mobile' => __('mobile.unavailable')]);
        }

        if (! $user->wasRecentlyCreated) {
            $this->invalidate->execute($user, $command->purpose);
        }

        $code = sprintf('%06d', random_int(0, 999999));
        $challenge->code_hash = $challenge->hashCode($code);
        $challenge->save();
        $this->queue->execute($challenge, $code);
        SecurityLog::record($command->purpose->value.'.requested', $user->id);

        return $challenge->id;
    }
}
