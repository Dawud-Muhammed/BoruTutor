<?php

declare(strict_types=1);

namespace App\Http\Resources\Family;

use App\Models\GuardianLink;
use App\Models\User;
use App\Services\Participation\Participation;

final class GuardianLinkResource
{
    /** @return array<string,mixed> */
    public static function present(GuardianLink $link, User $actor, ?User $other): array
    {
        $incoming = $link->learner_id === $actor->id;
        $state = $link->state();
        $available = $other && Participation::member($other);
        $name = $available && ($state === 'accepted' || ($incoming && $state === 'pending')) ? $other->name : null;

        return [
            'id' => $link->id,
            'incoming' => $incoming,
            'name' => $name,
            'suffix' => $incoming || $name !== null ? null : $link->target_suffix,
            'status' => $state,
            'expires' => $state === 'pending' ? $link->expires_at->toISOString() : null,
            'operations' => match (true) {
                $state === 'accepted' => ['revoke'],
                $state !== 'pending' => [],
                ! $incoming => ['cancel'],
                $available && hash_equals($link->target_hash, GuardianLink::target((string) $actor->mobile)) => ['decline', 'accept'],
                default => ['decline'],
            },
        ];
    }
}
