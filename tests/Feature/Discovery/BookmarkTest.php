<?php

declare(strict_types=1);

namespace Tests\Feature\Discovery;

use App\Actions\Profiles\PublishProfile;
use App\Models\User;
use App\Queries\SavedTutors;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\ProfileFixtures;
use Tests\TestCase;

final class BookmarkTest extends TestCase
{
    use ProfileFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $disk = Storage::fake('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('evidence'));
    }

    private function member(User $member): void
    {
        $this->actingAs($member)->withHeader('X-Profile-Scope', (string) $member->id)
            ->withSession(['member_version' => $member->session_version]);
    }

    public function test_guest_can_only_return_to_a_local_profile_and_never_auto_save(): void
    {
        $profile = '/tutors/'.Str::uuid();
        $this->get($profile.'/sign-in?next=https://example.test')->assertRedirect('/login')->assertSessionHas('url.intended', $profile);
        $this->get('/login')->assertSessionHas('url.intended', $profile);
        foreach (['//example.test', $profile.'?next=fly', '/saved-tutors', '/tutors/invalid'] as $target) {
            $this->withSession(['url.intended' => $target])->get('/login')->assertSessionMissing('url.intended');
        }
        $this->getJson('/saved-tutors')->assertUnauthorized();
        $this->putJson('/saved-tutors/'.Str::uuid())->assertUnauthorized();
        $this->assertDatabaseCount('tutor_bookmarks', 0);
    }

    public function test_saves_are_idempotent_private_and_removable_after_unpublishing(): void
    {
        $profile = $this->publishedTutor($tutor = User::factory()->create());
        $url = '/saved-tutors/'.$profile->public_id;
        $this->member($person = User::factory()->create());
        $this->putJson($url)->assertOk()->assertExactJson(['saved' => true]);
        $this->putJson($url)->assertOk()->assertExactJson(['saved' => true]);
        $this->assertDatabaseCount('tutor_bookmarks', 1);
        $list = $this->get('/saved-tutors')->assertOk();
        self::assertSame($profile->public_id, $list->inertiaProps('results.tutors.0.publicId'));
        self::assertTrue($list->inertiaProps('results.tutors.0.saved'));
        self::assertStringContainsString('no-store', $list->headers->get('Cache-Control'));
        $this->member($other = User::factory()->create());
        $this->deleteJson($url, ['user_id' => $person->id])->assertUnprocessable();
        $this->withHeader('X-Profile-Scope', (string) $person->id)->deleteJson($url)->assertForbidden();
        $this->postJson('/tutors/search')->assertForbidden();
        $this->postJson('/tutors/compare', ['ids' => [$profile->public_id]])->assertForbidden();
        $this->member($other);
        $this->deleteJson($url)->assertOk()->assertExactJson(['saved' => false]);
        $this->assertDatabaseCount('tutor_bookmarks', 1);
        self::assertSame([], $this->get('/saved-tutors?user_id='.$person->id)->inertiaProps('results.tutors'));
        $this->postJson('/tutors/search')->assertJsonPath('tutors.0.saved', false);
        $this->member($this->staffReviewer('tutor'));
        $this->get('/saved-tutors')->assertForbidden();
        $this->putJson($url)->assertForbidden();

        app(PublishProfile::class)->execute($tutor, $profile->version, false);
        $this->member($person);
        $this->putJson($url)->assertNotFound();
        $hidden = app(SavedTutors::class)->for($person);
        self::assertSame([], $hidden['results']['tutors']);
        self::assertSame([$profile->public_id], $hidden['unavailable']);
        self::assertStringNotContainsString('Hana', json_encode($hidden, JSON_THROW_ON_ERROR));
        $this->deleteJson($url)->assertOk();
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseCount('tutor_bookmarks', 0);
    }

    public function test_comparison_is_ordered_bounded_public_and_fails_closed_when_eligibility_changes(): void
    {
        $first = $this->publishedTutor(User::factory()->create());
        $second = $this->publishedTutor($member = User::factory()->create());
        $ids = [$second->public_id, $first->public_id];
        $request = ['ids' => $ids, 'area' => 'areaAirport', 'radius' => 3];
        $result = $this->postJson('/tutors/compare', $request)->assertOk()->assertJsonCount(2, 'tutors');
        self::assertSame($ids, array_column($result->json('tutors'), 'publicId'));
        $result->assertJsonPath('tutors.0.qualifications.0.title', 'Mathematics')->assertJsonPath('tutors.0.unit', 'hour');
        foreach (['evidence_uuid', 'evidence_id', 'user_id', 'mobile', 'phone', 'private', 'email', 'snapshot'] as $key) {
            $result->assertDontSee('"'.$key.'"', false);
        }
        foreach ([[], [...$ids, $first->public_id], [...$ids, strtoupper($first->public_id)], [...$ids, (string) Str::uuid(), (string) Str::uuid()], [1]] as $invalid) {
            $this->postJson('/tutors/compare', ['ids' => $invalid])->assertUnprocessable();
        }
        $this->postJson('/tutors/compare', ['ids' => [(string) Str::uuid()]])->assertNotFound();
        app(PublishProfile::class)->execute($member, $second->version, false);
        $this->postJson('/tutors/compare', $request)->assertNotFound()->assertDontSee('Hana');
    }

    public function test_coverage_is_optional_scoped_and_versioned_and_uses_public_landmarks_only(): void
    {
        $profile = $this->publishedTutor($user = User::factory()->create());
        $url = '/profile/service-area';
        $data = ['place' => 'areaStadium', 'radius' => 3, 'version' => $profile->version];
        $this->actingAs($user)->postJson($url, $data)->assertForbidden();
        $this->member($user);
        foreach ([['place' => 'home'], ['radius' => 0], ['lat' => 11.53], ['address' => 'test']] as $invalid) {
            $this->postJson($url, $invalid + $data)->assertUnprocessable();
        }
        $this->postJson($url, $data)->assertRedirect('/profile/tutor');
        $this->assertDatabaseHas('tutor_service_areas', ['user_id' => $user->id, 'place' => 'areaStadium', 'coverage_m' => 3000]);
        $this->postJson($url, $data)->assertJsonValidationErrors('version');
        $this->postJson('/tutors/search', ['area' => 'areaStadium', 'radius' => 1])->assertJsonPath('total', 1);
        $point = ['lat' => 11.5845302, 'lng' => 37.3830679, 'radius' => 3, 'ids' => [$profile->public_id]];
        $this->postJson('/tutors/compare', $point)->assertOk()->assertJsonPath('tutors.0.distance', 1)
            ->assertDontSee('11.5845302')->assertDontSee('37.3830679');
        $this->postJson('/tutors/compare', ['area' => 'areaStadium'] + $point)->assertUnprocessable();
        $this->postJson($url, ['place' => null, 'radius' => null, 'version' => $profile->refresh()->version])->assertRedirect();
        $this->assertDatabaseCount('tutor_service_areas', 0);
        self::assertSame(2, DB::table('access_events')->where('action', 'profile.coverage')->count());
    }
}
