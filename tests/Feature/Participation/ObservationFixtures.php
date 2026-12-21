<?php

declare(strict_types=1);

namespace Tests\Feature\Participation;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Family\RequestGuardianLink;
use App\Actions\Family\SaveFamilyRoster;
use App\Actions\Observation\RecordObserverConsent;
use App\Actions\Observation\RequestObservation;
use App\Actions\Participation\FreezeRoster;
use App\Models\FamilyRoster;
use App\Models\ObservationRequest;
use App\Models\ParticipationRevision;
use App\Models\User;
use App\Policies\ObservationPolicy;

trait ObservationFixtures
{
    use Participants;

    private function link(User $guardian, User $learner): int
    {
        $link = app(RequestGuardianLink::class)->execute($guardian, $learner->mobile);

        return app(ChangeGuardianLink::class)->execute($learner, $link->id, 'accept')->id;
    }

    /** @param list<int> $links */
    private function roster(User $guardian, array $links, ?FamilyRoster $previous = null): FamilyRoster
    {
        return app(SaveFamilyRoster::class)->execute($guardian, [
            'roster' => $previous?->id, 'version' => $previous?->version ?? 0, 'payer' => 0, 'customer' => $links[0],
            'format' => 'formatOnline', 'language' => 'teachEnglish',
            'learners' => array_map(static fn (int $id): array => [
                'link' => $id, 'grade' => 'gradeNine', 'subjects' => ['subjectMath'],
            ], $links),
        ]);
    }

    private function arrange(User $guardian, FamilyRoster $roster, User $tutor): ParticipationRevision
    {
        return app(FreezeRoster::class)->execute($guardian, 'family', $roster->id, $roster->version, $tutor);
    }

    private function observe(User $guardian, ParticipationRevision $revision): ObservationRequest
    {
        return app(RequestObservation::class)->execute($guardian, $revision->id);
    }

    private function accept(ObservationRequest $request, User ...$participants): void
    {
        foreach ($participants as $person) {
            app(RecordObserverConsent::class)->execute($person, $request->id, 'accept');
        }
    }

    private function allowed(User $guardian, ParticipationRevision $revision): bool
    {
        return app(ObservationPolicy::class)->allows($guardian, $revision->id);
    }
}
