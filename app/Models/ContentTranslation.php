<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
 * @property string|null $draft_slot
 * @property int|null $source_version
 * @property int|null $target_version
 * @property string|null $target_fingerprint
 * @property-read TranslationSource|null $source
 * @property int $attempts
 * @property string|null $provider
 * @property string|null $model
 * @property Carbon $updated_at
 */
#[Hidden(['text', 'draft_slot', 'target_fingerprint'])]
final class ContentTranslation extends Model
{
    use HasUuids;

    /** @return BelongsTo<TranslationSource,$this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(TranslationSource::class);
    }

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['text' => 'encrypted'];
    }
}
