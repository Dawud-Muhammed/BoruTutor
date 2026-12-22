<?php

declare(strict_types=1);

namespace Tests\Feature\Requests;

use App\Actions\Requests\SaveTutoringRequest;
use App\Queries\Offers\ProposalDesk;
use App\Queries\Work\FindWork;
use App\Services\Requests\RequestRevision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\OfferFixtures;
use Tests\TestCase;

final class AvailabilityTest extends TestCase
{
    use OfferFixtures, RefreshDatabase;

    private const MONDAY = ['day' => 1, 'start' => '16:00', 'end' => '18:00'];

    private const WEDNESDAY = ['day' => 3, 'start' => '10:00', 'end' => '11:30'];

    public function test_alternative_windows_survive_round_trips_without_creating_a_commitment(): void
    {
        $learner = $this->participant();
        $availability = ['flexible' => false, 'times' => [self::MONDAY, self::WEDNESDAY]];
        $request = $this->opportunity($learner, [
            'availability' => $availability, 'sessions' => 1, 'frequency' => 1,
            'calendar' => 'ethiopian', 'private_support' => 'Confidential detail',
        ]);
        $store = app(RequestRevision::class);
        $input = $store->input($store->latest($request), null, $learner->id);
        self::assertEquals($availability, $input['availability']);
        self::assertSame('ethiopian', $input['calendar']);
        $summary = ['flexible' => false, 'windows' => $availability['times']];
        $public = app(FindWork::class)->latest(null)[0];
        self::assertEquals($summary, $public['availability']);
        self::assertArrayNotHasKey('private_support', $public);
        $desk = app(ProposalDesk::class)->read($learner, $request)['request'];
        self::assertEquals($summary, $desk['availability']);
        self::assertSame(1, $desk['sessions']);
        self::assertSame(1, $desk['frequency']);
        $this->assertDatabaseCount('agreement_revisions', 0);
        $this->assertDatabaseCount('booking_sessions', 0);
        $this->assertDatabaseCount('participant_claims', 0);
    }

    public function test_shared_ranges_and_flexible_availability_stay_distinct_across_revisions(): void
    {
        $owner = $this->participant();
        $request = $this->openRequest($owner);
        $find = app(FindWork::class);
        self::assertSame([self::MONDAY, ['day' => 3, 'start' => '16:00', 'end' => '18:00']], $find->latest(null)[0]['availability']['windows']);
        $data = $this->requestData([
            'days' => range(1, 7), 'start' => '00:00', 'end' => '23:59',
            'availability' => ['flexible' => true, 'times' => []], 'duration' => 1439,
        ]);
        $save = app(SaveTutoringRequest::class);
        $save->execute($owner, $data, $request->public_id, $request->version);
        $retried = $save->execute($owner, $data, $request->public_id, $request->version);
        self::assertSame(2, $retried->revision);
        $this->assertDatabaseCount('request_revisions', 2);
        $this->assertDatabaseHas('request_revisions', ['revision' => 1, 'availability' => null]);
        self::assertSame(['flexible' => true, 'windows' => []], $find->latest(null)[0]['availability']);
    }

    public function test_duplicate_incomplete_or_inconsistent_ranges_cannot_be_saved(): void
    {
        $owner = $this->participant();
        foreach ([
            [], [self::MONDAY], [self::MONDAY, self::MONDAY], [self::WEDNESDAY, self::MONDAY],
            [self::MONDAY, self::WEDNESDAY + ['approved' => true]],
            [self::MONDAY, ['day' => 3, 'start' => '12:00']],
            [self::MONDAY, ['day' => 3, 'start' => '24:00', 'end' => '24:30']],
            [self::MONDAY, ['day' => 3, 'start' => '12:00', 'end' => '13:29']],
            [self::MONDAY, ['day' => 3, 'start' => '12:00', 'end' => '11:00']],
            [self::MONDAY, ['day' => '3', 'start' => '12:00', 'end' => '16:00']],
            [['day' => 1, 'start' => '09:00', 'end' => '11:00'], self::WEDNESDAY],
        ] as $ranges) {
            try {
                $this->draftRequest($owner, ['availability' => ['flexible' => false, 'times' => $ranges]]);
                self::fail('Unexpected availability');
            } catch (ValidationException $error) {
                self::assertArrayHasKey('availability', $error->errors());
            }
        }
        $this->assertDatabaseCount('tutoring_requests', 0);
        $this->expectException(ValidationException::class);
        $this->draftRequest($owner, ['availability' => ['flexible' => true, 'times' => []]]);
    }
}
