<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $source_id
 * @property string $revision
 * @property string $target
 * @property string $origin
 * @property string $status
 * @property string|null $detected
 * @property string|null $text
 * @property string|null $failure
 * @property int $attempts
 * @property string|null $provider
 * @property string|null $model
 * @property Carbon $updated_at
 */
#[Hidden(['text'])]
final class ContentTranslation extends Model
{
    use HasUuids;

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['text' => 'encrypted'];
    }
}
