<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Content\BrandAssets;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $version
 * @property int $creator_id
 * @property ?int $publisher_id
 * @property ?int $restored_from
 * @property ?CarbonImmutable $published_at
 * @property ?CarbonImmutable $discarded_at
 */
final class BrandingRevision extends Model
{
    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['published_at' => 'immutable_datetime', 'discarded_at' => 'immutable_datetime'];
    }

    public function draft(): bool
    {
        return ! $this->published_at && ! $this->discarded_at;
    }

    /** @return array<string,string> */
    public function assets(): array
    {
        return array_filter($this->only(array_keys(BrandAssets::OUTPUTS)), is_string(...));
    }
}
