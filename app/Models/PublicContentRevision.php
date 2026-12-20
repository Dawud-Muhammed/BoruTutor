<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $locale
 * @property int $version
 * @property array<string,string> $fields
 * @property list<string> $popular
 * @property ?int $creator_id
 * @property ?int $editor_id
 * @property ?int $publisher_id
 * @property ?int $restored_from
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property ?CarbonImmutable $published_at
 */
final class PublicContentRevision extends Model
{
    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['fields' => 'array', 'popular' => 'array', 'published_at' => 'immutable_datetime'];
    }

    /** @return array{locale:string, revision:int, fields:array<string,string>, popular:list<string>} */
    public function content(): array
    {
        return ['locale' => $this->locale, 'revision' => $this->version, 'fields' => $this->fields, 'popular' => $this->popular];
    }
}
