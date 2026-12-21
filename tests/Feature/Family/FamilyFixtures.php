<?php

declare(strict_types=1);

namespace Tests\Feature\Family;

use App\Actions\Family\ChangeGuardianLink;
use App\Actions\Family\RequestGuardianLink;
use App\Models\GuardianLink;
use App\Models\User;
use Tests\Feature\Participation\Participants;

trait FamilyFixtures
{
    use Participants;

    protected function setUpFamilyFixtures(): void
    {
        $this->withoutVite();
    }

    private function link(User $guardian, User $learner): GuardianLink
    {
        $request = app(RequestGuardianLink::class)->execute($guardian, $learner->mobile);

        return app(ChangeGuardianLink::class)->execute($learner, $request->id, 'accept');
    }

    /** @return array<string,mixed> */
    private function preparation(GuardianLink $first, ?GuardianLink $second = null): array
    {
        $rows = [['link' => $first->id, 'grade' => 'gradeNine', 'subjects' => ['subjectMath', 'subjectEnglish']]];
        if ($second) {
            $rows[] = ['link' => $second->id, 'grade' => 'gradeEleven', 'subjects' => ['subjectMath', 'subjectPhysics']];
        }

        return ['roster' => null, 'version' => 0, 'language' => 'teachEnglish', 'format' => 'formatOnline', 'payer' => 0, 'customer' => $first->id, 'learners' => $rows];
    }
}
