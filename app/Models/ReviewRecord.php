<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $queue_id
 * @property string $title
 * @property int|null $subject_id
 * @property int|null $assigned_to
 * @property bool $open
 * @property bool $consent
 * @property int $version
 * @property CarbonInterface|null $checked_at
 */
#[Hidden(['subject_id', 'assigned_to', 'assignee_category', 'consent', 'open', 'version'])]
final class ReviewRecord extends Model
{
    public $timestamps = false;

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'consent' => 'boolean', 'open' => 'boolean'];
    }
}
