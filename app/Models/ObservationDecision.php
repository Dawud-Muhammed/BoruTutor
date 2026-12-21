<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $request_id
 * @property int $participant_id
 * @property string $decision
 */
final class ObservationDecision extends Model
{
    public $timestamps = false;

    protected $hidden = ['participant_id', 'decision'];
}
