<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $kind
 * @property int $version
 * @property int|null $family_roster_id
 * @property int|null $study_group_id
 * @property int $tutor_id
 * @property int $payer_id
 * @property int $customer_id
 * @property string $format
 * @property string $language
 * @property-read Collection<int, ParticipationMember> $members
 */
final class ParticipationRevision extends Model
{
    public $timestamps = false;

    protected $visible = ['id', 'kind', 'version'];

    /** @return HasMany<ParticipationMember,$this> */
    public function members(): HasMany
    {
        return $this->hasMany(ParticipationMember::class, 'revision_id')->orderBy('id');
    }
}
