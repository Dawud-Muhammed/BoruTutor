<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ObservationRequest;
use App\Models\User;
use stdClass;

final class ObservationResource
{
    /** @return array<string, mixed> */
    public static function present(User $actor, stdClass $card, ?ObservationRequest $request): array
    {
        $observer = $card->observer_id === $actor->id;
        $decision = $request?->decision($actor->id);
        $state = $request?->outcome() ?? 'available';
        $operations = match (true) {
            $observer && $state === 'available' => ['request'],
            $observer && $state === 'pending' => ['cancel'],
            ! $observer && $decision === null && $state === 'pending' => ['accept', 'decline'],
            ! $observer && $decision === 'accepted' && in_array($state, ['pending', 'approved'], true) => ['withdraw'],
            default => [],
        };

        // Never serialize another participant's answers or a list of outstanding voters.
        return [
            'revision' => $card->revision_id,
            'kind' => $card->kind,
            'requestId' => $request?->id,
            'observer' => $card->name,
            'role' => $observer ? 'observer' : ($card->tutor_id === $actor->id ? 'host' : 'learner'),
            'state' => $state,
            'decision' => $decision,
            'operations' => $operations,
        ];
    }
}
