<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AccountCategory;
use App\Enums\ChallengePurpose;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Config;

/**
 * @property int $id
 * @property int $user_id
 * @property int $session_version
 * @property-read User $user
 * @property ChallengePurpose $purpose
 * @property string $destination
 * @property string $flow_hash
 * @property string $code_hash
 * @property int $attempts
 * @property int $max_attempts
 * @property int $resends
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $consumed_at
 * @property CarbonImmutable|null $invalidated_at
 * @property string|null $grant_hash
 * @property CarbonImmutable|null $grant_expires_at
 */
#[Hidden(['destination', 'flow_hash', 'code_hash', 'grant_hash'])]
final class AuthChallenge extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'destination' => 'encrypted',
            'purpose' => ChallengePurpose::class,
            'created_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
            'invalidated_at' => 'immutable_datetime',
            'grant_expires_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function lockForFlow(?int $id, string $flowHash): ?self
    {
        return self::lockForMember(self::query()->whereKey($id)->where('flow_hash', $flowHash));
    }

    public static function lockForDelivery(int $id): ?self
    {
        return self::lockForMember(self::query()->whereKey($id));
    }

    /**
     * Issuance, delivery and consumption all lock the member before the challenge.
     *
     * @param  Builder<self>  $query
     */
    private static function lockForMember(Builder $query): ?self
    {
        $user = User::query()->where('id', (clone $query)->select('user_id'))->lockForUpdate()->first();
        if (! $user) {
            return null;
        }

        return $query->where('user_id', $user->id)->lockForUpdate()->first()?->setRelation('user', $user);
    }

    public function isCurrentFor(User $user): bool
    {
        return $this->user_id === $user->id
            && $this->session_version === $user->session_version
            && $this->invalidated_at === null
            && $user->suspended_at === null
            && match ($this->purpose) {
                ChallengePurpose::Invitation => $user->category === AccountCategory::Staff && $user->staffStatus() === 'pending'
                    && $user->mobile === $this->destination,
                ChallengePurpose::Registration => ! $user->isPrivileged() && ! $user->hasVerifiedMobile() && $user->mobile === $this->destination,
                ChallengePurpose::Legacy => ! $user->isPrivileged() && $user->mobile === null && $user->email !== null,
                ChallengePurpose::Recovery => ($user->isPrivileged() ? $user->privilegedReady() : $user->isEligible()) && $user->mobile === $this->destination,
                ChallengePurpose::Change => ! $user->isPrivileged() && $user->isEligible() && $user->mobile !== $this->destination,
            };
    }

    public function canDeliverTo(User $user): bool
    {
        return $this->isCurrentFor($user) && ! $this->consumed_at
            && $this->expires_at->isFuture() && $this->attempts < $this->max_attempts;
    }

    public function hashCode(#[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', serialize([
            $this->user_id, $this->purpose, $this->flow_hash, $this->destination, $code,
        ]), Config::string('app.key'));
    }
}
