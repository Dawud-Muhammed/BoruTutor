<?php

declare(strict_types=1);

namespace Tests\Feature\Discovery;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ProfileFixtures;
use Tests\TestCase;

final class TutorSearchValidationTest extends TestCase
{
    use ProfileFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_search_errors_are_machine_readable_without_reflecting_or_flashing_private_values(): void
    {
        foreach ([
            ['min' => '2'], ['min' => '-1', 'unit' => 'hour'], ['max' => '1.001', 'unit' => 'week'], ['unit' => 'year'],
            ['unit' => 'hour', 'max' => '10000000000000'], ['max' => '20.39', 'min' => '20.40', 'unit' => 'session'],
            ['sort' => 'high'], ['sort' => 'nearest'], ['sort' => 'id desc'], ['lat' => 91, 'lng' => 37], ['lat' => 11],
            ['lng' => 181, 'lat' => 11], ['area' => 'areaBahirDar', 'lng' => 37, 'lat' => 11], ['radius' => 2],
            ['date' => now()->addYear()->toDateString()], ['date' => '2099-02-29', 'start' => '08:00', 'end' => '09:00'],
            ['date' => '2099-09-12', 'day' => 1, 'start' => '08:00', 'end' => '09:00'],
            ['date' => now()->subDay()->toDateString(), 'start' => '08:00', 'end' => '09:00'],
            ['day' => 8], ['end' => '14:00'], ['start' => '25:00'], ['start' => '08:00', 'end' => '08:00'],
            ['subject' => 'teachEnglish'], ['support' => ['supportText', 'supportText']], ['grade' => ['gradeNine']],
            ['page' => 10001], ['q' => str_repeat('ኢ', 101)], ['q' => '<script>'], ['unknown' => true],
        ] as $input) {
            $this->postJson('/tutors/search', $input)->assertUnprocessable()->assertJsonStructure(['error', 'errors']);
        }
        $this->post('/tutors/search', ['support' => ['supportText'], 'lat' => 11.534661, 'lng' => 37.392701, 'radius' => -1])
            ->assertUnprocessable()->assertDontSee('11.534661')->assertDontSee('37.392701')->assertDontSee('supportText')
            ->assertSessionMissing('_old_input');
    }

    public function test_only_coarse_origin_reaches_query_bindings_and_no_location_returns_to_session(): void
    {
        $input = ['lat' => 11.5936412, 'lng' => 37.3907781, 'radius' => 5];
        DB::enableQueryLog();
        try {
            $this->postJson('/tutors/search', $input)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
            $bindings = json_encode(array_column(DB::getQueryLog(), 'bindings'), JSON_THROW_ON_ERROR);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        self::assertStringContainsString('37.39,11.59', $bindings);
        foreach (['11.5936412', '37.3907781'] as $coordinate) {
            self::assertStringNotContainsString($coordinate, $bindings);
            self::assertStringNotContainsString($coordinate, serialize(session()->all()));
        }
        $this->get('/tutors?lat=11.5936412&lng=37.3907781')->assertRedirect('/tutors');
        self::assertStringNotContainsString('11.5936412', session()->previousUrl() ?? '');
    }

    public function test_only_approved_public_attributes_and_rounded_distance_enter_the_response(): void
    {
        $disk = Storage::fake('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('evidence'));
        $member = User::factory()->create();
        $profile = $this->publishedTutor($member);
        $input = ['q' => '  MaTheMatics   ', 'grade' => 'gradeNine', 'day' => '1', 'start' => '08:00', 'end' => '10:00',
            'format' => 'formatOnline', 'min' => '250.00', 'unit' => 'hour', 'support' => ['supportCaptions']];
        $this->postJson('/tutors/search', $input)->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('tutors.0.publicId', $profile->public_id)
            ->assertJsonPath('tutors.0.distance', null)->assertJsonPath('tutors.0.saved', false)
            ->assertDontSee('evidence_uuid')->assertDontSee('storage_key')->assertDontSee('user_id')
            ->assertDontSee('biography')->assertDontSee('snapshot')->assertDontSee('Confidential staff note')
            ->assertDontSee($member->email)->assertDontSee($member->mobile);
        $this->get('/tutors?lat=11.59364&lng=37.39077')->assertRedirect('/tutors');
        $this->get('/tutors?support[]=supportText')->assertRedirect('/tutors');
    }
}
