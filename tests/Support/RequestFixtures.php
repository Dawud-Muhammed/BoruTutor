<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Actions\Requests\PublishTutoringRequest;
use App\Actions\Requests\SaveTutoringRequest;
use App\Models\TutoringRequest;
use App\Models\User;
use Illuminate\Support\Str;

trait RequestFixtures
{
    /** @param array<string,mixed> $changes
     * @return array<string,mixed>
     */
    protected function requestData(array $changes = []): array
    {
        return array_replace([
            'operation_id' => (string) Str::uuid(), 'kind' => 'self', 'source' => null, 'source_version' => null, 'target' => null,
            'subject' => 'subjectMath', 'grade' => 'gradeTen', 'title' => 'Grade 10 Mathematics', 'brief' => 'Please help with quadratic equations.',
            'objective' => 'Solve equations independently.', 'format' => 'formatOnline', 'area' => null, 'language' => 'teachAmharic',
            'method' => 'methodPractice', 'days' => [1, 3], 'start' => '16:00', 'end' => '18:00', 'start_date' => now()->addMonth()->toDateString(),
            'duration' => 90, 'frequency' => 2, 'sessions' => 8, 'calendar' => 'gregorian', 'unit' => 'hour', 'amount' => '400.00', 'per_person' => false,
            'support' => [], 'private_support' => null,
        ], $changes);
    }

    /** @param array<string,mixed> $changes */
    protected function draftRequest(User $creator, array $changes = []): TutoringRequest
    {
        return app(SaveTutoringRequest::class)->execute($creator, $this->requestData($changes));
    }

    /** @param array<string,mixed> $changes */
    protected function openRequest(User $creator, array $changes = []): TutoringRequest
    {
        $draft = $this->draftRequest($creator, $changes);

        return app(PublishTutoringRequest::class)->execute($creator, $draft->public_id, $draft->version);
    }
}
