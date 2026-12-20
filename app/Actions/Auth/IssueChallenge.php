<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\ChallengeCommand;
use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Models\User;
use App\Services\Access\Authority;
use App\Support\Localization\FieldMessages;
use App\Support\SecurityLog;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
    public function execute(ChallengeCommand $command, Closure $resolve, ?User $owner = null): ?int
    {
        try {
            return DB::transaction(function () use ($command, $resolve, $owner): ?int {
                if ($command->purpose === ChallengePurpose::Invitation) {
                    app(Authority::class)->owner($owner ?? throw new AuthorizationException);
                }
                $inserted = DB::table('auth_commands')->insertOrIgnore([
                    'operation_id' => $command->operationId,
                    'fingerprint' => $command->fingerprint,
                    'created_at' => now(),
                ]);

                if (! $inserted) {
                    $previous = DB::table('auth_commands')->where('operation_id', $command->operationId)->first();
                    if (! $previous || ! hash_equals($previous->fingerprint, $command->fingerprint)) {
                        throw FieldMessages::failure('operation_id', 'mobile.conflict');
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
            throw FieldMessages::failure('mobile', 'mobile.unavailable');
        }
    }

    private function issue(ChallengeCommand $command, User $user, int $resends): int
    {
        $invitation = $command->purpose === ChallengePurpose::Invitation;
        $challenge = new AuthChallenge;
        $challenge->forceFill([
            'user_id' => $user->id,
            'session_version' => $user->session_version,
            'destination' => $command->mobile,
            'purpose' => $command->purpose,
            'flow_hash' => $command->flowHash,
            'expires_at' => now()->addMinutes(Config::integer($invitation ? 'mobile.invitation_minutes' : 'mobile.ttl_minutes')),
            'max_attempts' => Config::integer('mobile.max_attempts'),
            'attempts' => 0,
            'resends' => $resends,
        ]);

        if (! $challenge->isCurrentFor($user)) {
            throw FieldMessages::failure('mobile', 'mobile.unavailable');
        }

        if (in_array($command->purpose, [ChallengePurpose::Change, ChallengePurpose::Legacy], true)
            && User::where('mobile', $command->mobile)->where(fn ($query) => $query->whereNotNull('mobile_verified_at')->orWhere('category', '<>', 'member'))->exists()) {
            throw FieldMessages::failure('mobile', 'mobile.unavailable');
        }

        if (! $user->wasRecentlyCreated) {
            $this->invalidate->execute($user, $command->purpose);
        }

        $code = $invitation ? Str::random(32) : sprintf('%06d', random_int(0, 999999));
        $challenge->code_hash = $challenge->hashCode($code);
        $challenge->save();
        $this->queue->execute($challenge, $code);
        SecurityLog::record($command->purpose->value.'.requested', $user->id);

        return $challenge->id;
    }
}
