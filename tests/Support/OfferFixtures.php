<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Actions\Offers\SubmitOffer;
use App\Models\TutoringRequest;
use App\Models\User;
use Tests\Feature\Participation\ObservationFixtures;

trait OfferFixtures
{
    use ObservationFixtures,RequestFixtures;

    /** @param array<string,mixed> $changes
     * @return array<string,mixed> */
    protected function offer(array $changes = []): array
    {
        return array_replace(['amount' => '400', 'unit' => 'hour', 'minutes' => 90, 'sessions' => 1, 'frequency' => 1,
            'schedule' => 'Tuesday mornings', 'approach' => 'Worked examples', 'message' => 'I can explain this topic.',
            'clarification' => null, 'support' => [], 'format' => 'formatOnline', 'per_person' => false], $changes);
    }

    /** @param array<string,mixed> $changes */
    protected function opportunity(User $creator, array $changes = []): TutoringRequest
    {
        return $this->openRequest($creator, $changes + ['grade' => 'gradeNine', 'language' => 'teachEnglish']);
    }

    /** @param array<string,mixed> $changes */
    protected function apply(User $actor, TutoringRequest $r, array $changes = []): int
    {
        return app(SubmitOffer::class)->execute($actor, $r, $r->revision, null, 0, $this->offer($changes));
    }
}
