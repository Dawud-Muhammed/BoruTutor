<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tool
 * @property string|null $appearance
 * @property int|null $revision
 * @property CarbonInterface|null $expires_at
 * @property CarbonInterface|null $executed_at
 */
#[Hidden(['appearance', 'revision'])]
final class AssistantExecution extends Model
{
    use HasUuids;

    public $timestamps = false;

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['appearance' => 'encrypted', 'revision' => 'integer', 'expires_at' => 'datetime', 'executed_at' => 'datetime'];
    }

    public function confirmable(?User $actor): bool
    {
        return $actor && $actor->can('manage', $actor) && $this->tool === 'prepare_appearance'
            && $this->revision === $actor->display_revision && $this->executed_at === null && $this->expires_at?->isFuture();
    }
}
