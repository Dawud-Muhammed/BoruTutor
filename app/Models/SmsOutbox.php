<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property int $challenge_id
 * @property string $locale
 * @property string $status
 * @property string $request_id
 * @property string|null $code
 */
#[Hidden(['code'])]
final class SmsOutbox extends Model
{
    use HasUuids;

    protected $table = 'sms_outbox_messages';

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['code' => 'encrypted'];
    }

    /** @return BelongsTo<AuthChallenge,$this> */
    public function challenge(): BelongsTo
    {
        return $this->belongsTo(AuthChallenge::class);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function dispatchable(Builder $query): void
    {
        // A dead worker loses its claim before the database queue makes its job visible again.
        $query->where('status', 'pending')->orWhere(function (Builder $query): void {
            $query->where('status', 'sending')->where('updated_at', '<=', now()->subMinute());
        });
    }

    /** @param array<int,int> $challengeIds */
    public static function discardPending(array $challengeIds): void
    {
        if ($challengeIds === []) {
            return;
        }

        self::query()->whereIn('challenge_id', $challengeIds)
            ->whereIn('status', ['pending', 'sending'])
            ->update(['status' => 'suppressed', 'code' => null]);
    }
}
