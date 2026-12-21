<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Participation\Participation;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $study_group_id
 * @property int $leader_id
 * @property int|null $user_id
 * @property string $status
 * @property string $suffix
 * @property string $recipient_digest
 * @property CarbonInterface $expires_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
final class GroupInvitation extends Model
{
    protected $visible = ['id'];

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime'];
    }

    public static function recipientDigest(int $groupId, string $mobile): string
    {
        return hash_hmac('sha256', "group:{$groupId}:{$mobile}", app('encrypter')->getKey());
    }

    public function expire(User $actor, ?CarbonInterface $at = null): bool
    {
        if ($this->status !== 'pending' || $this->expires_at->isAfter($at ?? now())) {
            return false;
        }
        $this->status = 'expired';
        $this->save();
        Participation::record($actor, 'group.expired', $this->id);

        return true;
    }
}
