<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $public_id
 * @property int $creator_id
 * @property int $customer_id
 * @property int $payer_id
 * @property int|null $target_id
 * @property int $revision
 * @property int $version
 * @property string $status
 * @property CarbonInterface|null $published_at
 */
final class TutoringRequest extends Model
{
    protected $visible = ['public_id'];

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }
}
