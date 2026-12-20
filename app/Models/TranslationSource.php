<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $kind
 * @property string $reference
 * @property string $field
 * @property string $revision
 * @property int|null $owner_id
 * @property bool $public
 * @property bool $published
 * @property bool $allow_external
 * @property string|null $language
 * @property string $original
 * @property list<string>|null $protected_terms
 */
#[Hidden(['original', 'protected_terms', 'owner_id'])]
final class TranslationSource extends Model
{
    use HasUuids;

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['original' => 'encrypted', 'protected_terms' => 'encrypted:array'];
    }

    /** @return array{id:string, original:string, language:?string, revision:string} */
    public function content(): array
    {
        return ['id' => $this->id, 'original' => $this->getAttribute('original'), 'language' => $this->language, 'revision' => $this->revision];
    }
}
