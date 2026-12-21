<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $revision_id
 * @property int $user_id
 * @property int|null $guardian_link_id
 * @property string $grade
 */
final class ParticipationMember extends Model
{
    public $timestamps = false;

    protected $visible = ['id'];
}
