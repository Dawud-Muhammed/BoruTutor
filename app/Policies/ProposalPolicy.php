<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TutoringRequest;
use App\Models\User;
use App\Services\Offers\TutorMatch;
use App\Services\Participation\Participation;
use Illuminate\Support\Facades\DB;

final readonly class ProposalPolicy
{
    public function __construct(private TutorMatch $match) {}

    public function member(User $actor, bool $lock = false): void
    {
        $current = User::whereKey($actor->id)->when($lock, fn ($q) => $q->sharedLock())->first();
        abort_unless($current && Participation::member($current) && $actor->session_version === $current->session_version, 403);
    }

    public function customer(User $actor, TutoringRequest $request): bool
    {
        return $request->customer_id === $actor->id;
    }

    /** Prior applicants retain only their own records. */
    public function view(User $actor, TutoringRequest $request): bool
    {
        $this->member($actor);
        if ($request->status === 'draft') {
            return false;
        }
        if ($this->customer($actor, $request)) {
            return true;
        }
        if ($request->target_id !== null && $request->target_id !== $actor->id) {
            return false;
        }
        $own = ['request_id' => $request->id, 'tutor_id' => $actor->id];

        return DB::table('tutor_proposals')->where($own)->exists()
            || DB::table('tutor_invitations')->where($own)->exists()
            || ($request->status === 'open' && ! $request->target_id && $this->match->can($request, $actor));
    }
}
