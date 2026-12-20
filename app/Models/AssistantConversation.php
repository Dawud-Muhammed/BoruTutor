<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $title
 */
#[Hidden(['owner', 'user_id', 'title'])]
final class AssistantConversation extends Model
{
    use HasUuids;

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['title' => 'encrypted'];
    }

    /** @return Builder<self> */
    public static function owned(string $owner, ?User $actor): Builder
    {
        return self::query()->where('owner', $owner)->where('user_id', $actor?->id)->where('expires_at', '>', now());
    }
}
