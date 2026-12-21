<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $revision_id
 * @property int $guardian_link_id
 * @property int $observer_id
 * @property string $purpose
 * @property CarbonInterface|null $cancelled_at
 * @property CarbonInterface|null $superseded_at
 * @property-read ParticipationRevision $revision
 * @property-read Collection<int, ObservationDecision> $decisions
 */
final class ObservationRequest extends Model
{
    public const PURPOSE = 'learning_support';

    public $timestamps = false;

    protected $visible = ['id', 'revision_id', 'purpose'];

    /** @return BelongsTo<ParticipationRevision,$this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(ParticipationRevision::class, 'revision_id');
    }

    /** @return HasMany<ObservationDecision,$this> */
    public function decisions(): HasMany
    {
        return $this->hasMany(ObservationDecision::class, 'request_id')->orderBy('id');
    }

    /** @return list<int> */
    public function required(): array
    {
        return [$this->revision->tutor_id, ...$this->revision->members->pluck('user_id')->values()->all()];
    }

    public function decision(int $participantId): ?string
    {
        return $this->decisions->last(static fn (ObservationDecision $item): bool => $item->participant_id === $participantId)?->decision;
    }

    /** Decisions are append-only. A withdrawal never erases the original answer. */
    public function outcome(): string
    {
        if ($this->superseded_at !== null) {
            return 'superseded';
        }
        if ($this->cancelled_at !== null) {
            return 'cancelled';
        }
        $responses = $this->decisions->pluck('decision', 'participant_id')->all();
        if (in_array('withdrawn', $responses, true)) {
            return 'withdrawn';
        }
        if (in_array('declined', $responses, true)) {
            return 'declined';
        }
        $required = $this->required();

        return count($required) > 1 && array_all($required, static fn (int $id): bool => ($responses[$id] ?? null) === 'accepted')
            ? 'approved' : 'pending';
    }
}
