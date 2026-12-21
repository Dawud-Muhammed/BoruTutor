<?php

declare(strict_types=1);

namespace App\Actions\Family;

use App\Models\GuardianLink;
use App\Models\User;
use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;
use App\Support\MobileNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

final class RequestGuardianLink
{
    public function execute(User $guardian, string $mobile): GuardianLink
    {
        $mobile = MobileNumber::requireCanonical($mobile);

        return Participation::write($guardian, function (User $actor) use ($mobile): GuardianLink {
            Gate::forUser($actor)->authorize('create', GuardianLink::class);
            if ($mobile === $actor->mobile) {
                throw FieldMessages::failure('mobile', 'family.familySelf');
            }

            $target = GuardianLink::target($mobile);
            $learner = User::where('mobile', $mobile)->lockForUpdate()->first();
            $sent = GuardianLink::where('guardian_id', $actor->id)->where('target_hash', $target);
            $live = (clone $sent)->when($learner, static function (Builder $query, User $other) use ($actor): void {
                $query->orWhere(fn (Builder $pair) => $pair->whereIn('guardian_id', [$actor->id, $other->id])->whereIn('learner_id', [$actor->id, $other->id]));
            });
            $links = GuardianLink::whereIn('id', $live->select('id'))->whereIn('status', ['pending', 'accepted'])->orderBy('id')->lockForUpdate()->get();
            foreach ($links as $link) {
                if ($link->state() !== 'expired') {
                    if ($link->guardian_id === $actor->id) {
                        return $link;
                    }
                    // Never create a reciprocal relationship. Continue looking for
                    // the sender's existing masked receipt before issuing a new one.
                    $learner = null;

                    continue;
                }
                $link->status = 'expired';
                $link->ended_at = $link->expires_at;
                $link->save();
                Participation::record($actor, 'guardian.expired', $link->id);
            }
            if ($sent->where('created_at', '>', now()->subDay())->count() >= 3) {
                throw FieldMessages::failure('mobile', 'family.familyLimit');
            }

            // Unmatched, ineligible and reciprocal targets get the same cancellable receipt.
            // It can never be claimed, even by a later owner of that number.
            $link = new GuardianLink;
            $link->guardian_id = $actor->id;
            $link->learner_id = $learner && Participation::member($learner) ? $learner->id : null;
            $link->target_hash = $target;
            $link->target_suffix = substr($mobile, -4);
            $link->status = 'pending';
            $link->expires_at = now()->addDays(7);
            $link->save();
            Participation::record($actor, 'guardian.requested', $link->id, 1, $link->learner_id === null ? [] : [$link->learner_id]);

            return $link;
        });
    }
}
