<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $user_id
 * @property string $public_id
 * @property int $version
 * @property string|null $display_name
 * @property string|null $introduction
 * @property string|null $headline
 * @property string|null $biography
 * @property int|null $rate_santim
 * @property string|null $unit
 * @property string $timezone
 * @property bool $published
 * @property int|null $portrait_revision
 * @property-read User $member
 */
final class MemberProfile extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $visible = ['public_id'];

    /** @return BelongsTo<User,$this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
