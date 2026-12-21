<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $record_id
 * @property int $revision
 * @property string $kind
 * @property string $status
 * @property string $display_name
 * @property CarbonInterface $submitted_at
 * @property array<string,mixed> $snapshot
 * @property-read ReviewRecord $record
 */
final class ProfileSubmission extends Model
{
    public $timestamps = false;

    protected $visible = ['id', 'kind', 'revision', 'display_name', 'submitted_at', 'status'];

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['snapshot' => 'encrypted:array', 'submitted_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ReviewRecord,$this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(ReviewRecord::class, 'record_id');
    }
}
