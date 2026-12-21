<?php

declare(strict_types=1);

namespace App\Models;

use App\Actions\Observation\InvalidateObservation;
use App\Services\Agreements\AgreementAccessChanges;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $leader_id
 * @property int $version
 * @property string $status
 * @property string $name
 * @property string $objective
 * @property string $subject
 * @property string $grade
 * @property string $language
 * @property string $format
 * @property string|null $area
 * @property string|null $accommodation
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
final class StudyGroup extends Model
{
    protected $visible = ['id'];

    /** Called under the group lock after changing the active roster. */
    public function revise(User $actor): void
    {
        $this->version++;
        $this->save();
        app(InvalidateObservation::class)->forGroup($actor, $this->id);
        app(AgreementAccessChanges::class)->notify($actor, 'group', $this->id);
    }
}
