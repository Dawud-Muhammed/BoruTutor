<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Services\Participation\Participation;

final class TutoringRequestPolicy
{
    public function manage(User $actor, TutoringRequest $request): bool
    {
        $owner = $request->published_at ? $request->customer_id : $request->creator_id;

        return Participation::member($actor) && $actor->id === $owner;
    }

    public function edit(User $actor, TutoringRequest $request): bool
    {
        return $this->manage($actor, $request) && in_array($request->status, ['draft', 'open'], true);
    }
}
