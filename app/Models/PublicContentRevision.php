<?php

declare(strict_types=1);

namespace App\Models;

use App\Queries\PublishedContent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $locale
 * @property int $version
 * @property array<string,string> $fields
 * @property list<string> $popular
 * @property ?array<string,array{hash:string,mode:string,version:int,actor:?int}> $reviews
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
        return ['fields' => 'array', 'reviews' => 'array', 'popular' => 'array', 'published_at' => 'immutable_datetime'];
    }

    /** Supply the four new labels without changing the bytes of a historical release.
     * @return array<string,string>
     */
    public function getFieldsAttribute(string $value): array
    {
        $fields = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        if (! array_key_exists('logoAlt', $fields)) {
            $fields += array_intersect_key(PublishedContent::initial($this->locale), array_flip(['logoAlt', 'heroAlt', 'searchLabel', 'signupLabel']));
        }

        return $fields;
    }

    /** @return array{locale:string, revision:int, fields:array<string,string>, popular:list<string>} */
    public function content(): array
    {
        return ['locale' => $this->locale, 'revision' => $this->version, 'fields' => $this->fields, 'popular' => $this->popular];
    }
}
