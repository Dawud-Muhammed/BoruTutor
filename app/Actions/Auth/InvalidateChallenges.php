<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\ChallengePurpose;
use App\Models\AuthChallenge;
use App\Models\SmsOutbox;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class InvalidateChallenges
{
    /** The caller holds the user lock for this transaction. */
    public function execute(User $user, ?ChallengePurpose $purpose = null): void
    {
        $ids = AuthChallenge::query()->where('user_id', $user->id)
            ->when($purpose, fn (Builder $query) => $query->where('purpose', $purpose))
            ->whereNull('invalidated_at')
            ->where(fn (Builder $query) => $query->whereNull('consumed_at')->orWhereNotNull('grant_hash'))
            ->pluck('id')->all();

        if ($ids !== []) {
            AuthChallenge::whereKey($ids)->update([
                'invalidated_at' => now(),
                'grant_hash' => null,
                'grant_expires_at' => null,
            ]);
            SmsOutbox::discardPending($ids);
        }
    }
}
