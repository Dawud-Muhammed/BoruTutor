<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $role
 * @property string $locale
 * @property string|null $provider
 * @property string $content
 */
#[Hidden(['content'])]
final class AssistantMessage extends Model
{
    public $timestamps = false;

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['content' => 'encrypted'];
    }

    /** @return HasMany<AssistantExecution,$this> */
    public function executions(): HasMany
    {
        return $this->hasMany(AssistantExecution::class, 'message_id');
    }
}
