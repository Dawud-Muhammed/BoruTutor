<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Actions\Media\ChangeProfilePhoto;
use App\Models\MemberProfile;
use App\Models\User;
use App\Queries\PublicTutor;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\ProfileFixtures;
use Tests\TestCase;

final class TutorPortraitTest extends TestCase
{
    use ProfileFixtures, RefreshDatabase;

    private User $member;

    private MemberProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();
        $disk = Storage::fake('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('evidence'));
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('photos'));
        $this->seed(ReferenceSeeder::class);
        $this->member = User::factory()->create();
        app(ChangeProfilePhoto::class)->replace($this->member, 0, UploadedFile::fake()->image('one.jpg', 600, 450));
        $this->profile = $this->publishedTutor($this->member->refresh());
        $this->withHeader('X-Profile-Scope', (string) $this->member->id);
    }

    private function consent(?int $revision): TestResponse
    {
        return $this->actingAs($this->member)->postJson(route('profile.portrait'), [
            'version' => $this->profile->refresh()->version,
            'revision' => $revision,
        ]);
    }

    private function urlForRevision(int $revision): string
    {
        return route('portrait.show', [$this->profile->public_id, $revision], false);
    }

    public function test_only_explicit_opt_in_shares_the_processed_image_and_withdrawal_preserves_the_account_photo(): void
    {
        $url = $this->urlForRevision(1);
        $project = app(PublicTutor::class);
        $this->assertNull($project->published($this->profile->public_id)['portrait']);
        $this->getJson($url)->assertNotFound();
        $this->consent(1)->assertRedirect('/profile/tutor');
        $projection = $project->published($this->profile->public_id);
        $this->assertSame($url, $projection['portrait']);
        $this->assertStringNotContainsString($this->member->photo_uuid, json_encode($projection, JSON_THROW_ON_ERROR));
        $account = route('photo.show', $this->member->photo_uuid);
        $privateImage = $this->get($account)->assertOk()->getContent();
        $response = $this->actingAsGuest()->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame([256, 256, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($response->getContent()), 0, 3));
        $this->assertSame($privateImage, $response->getContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->getJson($account)->assertUnauthorized();

        $this->consent(null)->assertRedirect();
        $this->get($account)->assertOk();
        $this->actingAsGuest()->getJson($url)->assertNotFound();
        $this->assertNull($project->published($this->profile->public_id)['portrait']);
    }

    public function test_replacing_or_removing_the_photo_revokes_previously_issued_urls_and_never_transfers_consent(): void
    {
        $this->consent(1)->assertRedirect();
        $url = $this->urlForRevision(1);
        $this->withHeader('X-Photo-Scope', (string) $this->member->id)
            ->postJson(route('photo.store'), [
                'revision' => 1, 'photo' => UploadedFile::fake()->createWithContent('broken.png', 'invalid'),
            ])->assertUnprocessable();
        $this->actingAsGuest()->get($url)->assertOk();
        $this->actingAs($this->member)->postJson(route('photo.store'), [
            'revision' => 1, 'photo' => UploadedFile::fake()->image('two.png', 800, 640),
        ])->assertOk();
        $new = $this->urlForRevision(2);
        $this->actingAsGuest()->getJson($url)->assertNotFound();
        $this->getJson($new)->assertNotFound();
        $this->assertNull(app(PublicTutor::class)->published($this->profile->public_id)['portrait']);
        $this->consent(1)->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->consent(2)->assertRedirect();
        $this->actingAsGuest()->get($new)->assertOk();
        $this->actingAs($this->member->refresh())->deleteJson(route('photo.destroy'), ['revision' => 2])->assertOk();
        $this->actingAsGuest()->getJson($new)->assertNotFound();
        $this->assertNull(app(PublicTutor::class)->published($this->profile->public_id)['portrait']);
    }

    public function test_private_preview_is_only_available_to_the_eligible_member(): void
    {
        $this->consent(1)->assertRedirect();
        $url = $this->urlForRevision(1);
        $this->postJson(route('profile.publish'), [
            'version' => $this->profile->refresh()->version, 'published' => false,
        ])->assertRedirect();
        $this->assertSame($url, app(PublicTutor::class)->preview($this->member)['portrait']);
        $this->get($url)->assertOk();
        $this->actingAsGuest()->getJson($url)->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();

        $this->attachEvidence($this->member);
        $this->actingAs($this->member)->getJson($url)->assertNotFound();
    }
}
