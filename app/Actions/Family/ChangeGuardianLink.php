<?php

declare(strict_types=1);

namespace App\Actions\Family;

use App\Actions\Observation\InvalidateObservation;
use App\Models\GuardianLink;
use App\Models\User;
use App\Services\Agreements\AgreementAccessChanges;
use App\Services\Participation\Participation;
use App\Support\Localization\FieldMessages;
use Illuminate\Support\Facades\Gate;

final class ChangeGuardianLink
{
    public function execute(User $actor, int $id, string $operation): GuardianLink
    {
        return Participation::write($actor, function (User $fresh) use ($id, $operation): GuardianLink {
            $link = GuardianLink::lockForUpdate()->findOrFail($id);
            Gate::forUser($fresh)->authorize('change', [$link, $operation]);
            $target = match ($operation) {
                'accept' => 'accepted',
                'decline' => 'declined',
                'cancel' => 'cancelled',
                'revoke' => 'revoked',
                default => throw FieldMessages::failure('form', 'family.familyUnavailable'),
            };
            $otherId = $fresh->id === $link->guardian_id ? $link->learner_id : $link->guardian_id;
            $other = $otherId ? User::lockForUpdate()->find($otherId) : null;
            if ($operation === 'accept' && (! $other || ! Participation::member($other)
                || ! hash_equals($link->target_hash, GuardianLink::target((string) $fresh->mobile)))) {
                throw FieldMessages::failure('form', 'family.familyUnavailable');
            }
            if ($target === $link->status) {
                return $link;
            }
            if ($link->state() !== ($operation === 'revoke' ? 'accepted' : 'pending')) {
                throw FieldMessages::failure('form', 'family.familyUnavailable');
            }

            $link->status = $target;
            if ($operation === 'accept') {
                $acceptedAt = now();
                if ($acceptedAt->greaterThanOrEqualTo($link->expires_at)) {
                    throw FieldMessages::failure('form', 'family.familyUnavailable');
                }
                $link->accepted_at = $acceptedAt;
            } else {
                $link->ended_at = now();
            }
            $link->save();
            if ($operation === 'revoke') {
                app(InvalidateObservation::class)->forLink($fresh, $link->id);
                app(AgreementAccessChanges::class)->notify($fresh, 'link', $link->id);
            }
            Participation::record($fresh, 'guardian.'.$target, $link->id, 1, $other && Participation::member($other) ? [$other->id] : []);

            return $link;
        });
    }
}
