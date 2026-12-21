<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Actions\Access\ManageGrants;
use App\Actions\Auth\DeleteMemberAccount;
use App\Actions\Media\ChangeTutorEvidence;
use App\Enums\AccountCategory;
use App\Models\Media;
use App\Models\MemberProfile;
use App\Models\User;
use App\Support\Localization\Languages;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\ProfileFixtures;
use Tests\TestCase;

final class TutorEvidenceTest extends TestCase
{
    use ProfileFixtures, RefreshDatabase;

    private User $member;

    private MemberProfile $profile;

    private int $qualification;

    protected function setUp(): void
    {
        parent::setUp();
        $disk = Storage::fake('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('evidence'));
        $this->seed(ReferenceSeeder::class);
        $this->member = User::factory()->create();
        $this->profile = $this->tutor($this->member);
        $this->qualification = DB::table('tutor_qualifications')->where('user_id', $this->member->id)->sole()->id;
    }

    private function upload(?UploadedFile $file = null, ?int $version = null): TestResponse
    {
        return $this->actingAs($this->member)->withHeader('X-Profile-Scope', (string) $this->member->id)
            ->postJson(route('evidence.store', $this->qualification), [
                'version' => $version ?? $this->profile->refresh()->version,
                'evidence' => $file ?? UploadedFile::fake()->image('certificate.png', 750, 420),
            ]);
    }

    public function test_encrypted_review_image_is_private_unindexed_and_bound_to_one_qualification(): void
    {
        $this->upload()->assertRedirect('/profile/tutor');
        $media = Media::where('purpose', 'tutor_evidence')->sole();
        $this->assertDatabaseHas('tutor_qualifications', ['id' => $this->qualification, 'evidence_uuid' => $media->public_id]);
        $url = route('evidence.show', $media->public_id);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('noindex', $response->headers->get('X-Robots-Tag'));
        $this->assertSame([750, 420, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($response->getContent()), 0, 3));
        $encrypted = Storage::disk('private-media')->get($media->storage_key);
        $this->assertFalse(@getimagesizefromstring($encrypted));
        $this->assertSame($response->getContent(), decrypt($encrypted, false));
        $this->getJson(route('photo.show', $media->public_id))->assertNotFound();

        $other = User::factory()->create();
        $this->actingAs($other)->getJson($url)->assertNotFound()->assertDontSee($media->storage_key);
        $this->withHeader('X-Profile-Scope', (string) $other->id)->postJson(route('evidence.store', $this->qualification), [
            'version' => 0, 'evidence' => UploadedFile::fake()->image('alien.jpg'),
        ])->assertNotFound();
        $this->deleteJson(route('evidence.destroy', $this->qualification), ['version' => 0])->assertNotFound();
        $this->actingAs(User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]))
            ->getJson($url)->assertNotFound();

        Storage::disk('private-media')->put($media->storage_key, 'damaged');
        $this->actingAs($this->member)->getJson($url)->assertStatus(503)->assertDontSee($media->storage_key);
    }

    public function test_cross_account_tabs_unknown_fields_and_oversized_or_disguised_files_are_refused(): void
    {
        $url = route('evidence.store', $this->qualification);
        $this->postJson($url)->assertUnauthorized();
        $this->actingAs($this->member)->withHeader('X-Profile-Scope', 'unrelated')->postJson($url)->assertForbidden();
        $this->withHeader('X-Profile-Scope', (string) $this->member->id)
            ->postJson($url, ['version' => 1, 'evidence_uuid' => fake()->uuid()])->assertUnprocessable();
        $this->upload(UploadedFile::fake()->image('bad.jpg')->size(2049))->assertStatus(413);
        $this->upload(UploadedFile::fake()->image('wide.png', 8193, 1))->assertUnprocessable();
        $this->upload(UploadedFile::fake()->image('photo.webp'))->assertUnprocessable();
        $this->upload(UploadedFile::fake()->createWithContent('copy.pdf', UploadedFile::fake()->image('a.jpg')->get()))
            ->assertUnprocessable();
        $this->upload(UploadedFile::fake()->createWithContent('test.jpg', UploadedFile::fake()->image('test.png')->get()))
            ->assertUnprocessable();
        $this->upload(UploadedFile::fake()->createWithContent('copy.php.png', UploadedFile::fake()->image('a.png')->get()))
            ->assertUnprocessable();
        $this->upload()->assertTooManyRequests();
        $this->assertDatabaseCount('media', 0);
        $this->assertSame([], Storage::disk('private-media')->allFiles());
    }

    public function test_interrupted_upload_does_not_remove_a_saved_file_and_uses_localized_feedback(): void
    {
        $this->upload()->assertRedirect();
        $original = Media::sole();
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $this->member->forceFill(['locale' => $locale])->save();
            $temporary = UploadedFile::fake()->image('sample.png');
            $incomplete = new UploadedFile($temporary->getPathname(), 'sample.png', 'image/png', UPLOAD_ERR_PARTIAL, true);
            $this->upload($incomplete)->assertUnprocessable()
                ->assertJsonPath('message', __('photo.evidenceFileInvalid', [], $locale));
        }
        $this->assertDatabaseCount('media', 1);
        $this->get(route('evidence.show', $original->public_id))->assertOk();
    }

    public function test_failed_replacement_and_replayed_version_cannot_destroy_the_current_file(): void
    {
        $version = $this->profile->version;
        $this->upload()->assertRedirect();
        $this->upload(version: $version)->assertUnprocessable()->assertJsonValidationErrors('version');
        $original = Media::sole();
        $this->deleteJson(route('evidence.destroy', $this->qualification), ['version' => $version])
            ->assertUnprocessable()->assertJsonValidationErrors('version');
        Storage::shouldReceive('disk')->once()->andThrow(new RuntimeException('private path'));
        $this->upload()->assertStatus(503)->assertDontSee('private path');
        $this->assertSame('active', $original->refresh()->status);
        $this->assertDatabaseHas('tutor_qualifications', ['id' => $this->qualification, 'evidence_uuid' => $original->public_id]);
        $this->assertDatabaseHas('media', ['status' => 'failed']);
    }

    public function test_unsubmitted_evidence_can_be_removed_and_pruned_without_breaking_draft(): void
    {
        $this->upload()->assertRedirect();
        $record = Media::sole();
        $this->deleteJson(route('evidence.destroy', $this->qualification), ['version' => $this->profile->refresh()->version])
            ->assertRedirect('/profile/tutor');
        $this->assertDatabaseHas('tutor_qualifications', ['id' => $this->qualification, 'evidence_uuid' => null]);
        $this->getJson(route('evidence.show', $record->public_id))->assertNotFound();
        $this->artisan('media:prune')->assertSuccessful();
        $this->assertModelMissing($record);
        Storage::disk('private-media')->assertMissing($record->storage_key);

        $this->upload()->assertRedirect();
        app(DeleteMemberAccount::class)->execute($this->member);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->artisan('media:prune')->assertSuccessful();
        $this->assertDatabaseCount('media', 0);
        $this->assertSame([], Storage::disk('private-media')->allFiles());
    }

    public function test_outer_transaction_rollback_removes_files_reservations_and_audit_receipts(): void
    {
        DB::beginTransaction();
        app(ChangeTutorEvidence::class)->execute($this->member, $this->qualification, $this->profile->version,
            UploadedFile::fake()->image('example.png'));
        $this->assertCount(1, Storage::disk('private-media')->allFiles());
        DB::rollBack();
        $this->assertSame([], Storage::disk('private-media')->allFiles());
        $this->assertDatabaseCount('media', 0);
        $this->assertDatabaseMissing('access_events', ['action' => 'evidence.saved']);
    }

    public function test_staff_delivery_requires_the_exact_submission_and_current_permission_on_every_read(): void
    {
        $this->upload()->assertRedirect();
        $media = Media::sole();
        $submission = $this->submitProfile($this->member, 'tutor');
        $url = route('evidence.review', [$submission, $media->public_id]);
        $this->getJson($url)->assertForbidden();

        $this->actingAs($this->staffReviewer('basic'))->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get($url)->assertNotFound();
        $staff = $this->staffReviewer('tutor');
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->get(route('evidence.review', [$submission + 1, $media->public_id]))->assertNotFound();
        $this->get(route('evidence.review', [$submission, fake()->uuid()]))->assertNotFound();
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(1, DB::table('access_events')->where('action', 'evidence.viewed')
            ->where('actor_id', $staff->id)->where('reference', (string) $media->id)
            ->where('after->record_id', $submission)->count());

        $owner = User::where('category', 'owner')->first() ?? User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $grant = DB::table('staff_grants')->where('staff_id', $staff->id)->whereNull('revoked_at')->sole();
        app(ManageGrants::class)->revoke($owner, $staff->id, $staff->refresh()->access_version, $grant->id, 'security');
        $this->get($url)->assertNotFound();
        $this->actingAs($owner)->get($url)->assertForbidden();
        $this->assertDatabaseHas('access_events', ['actor_id' => $staff->id, 'target' => 'evidence', 'outcome' => 'denied']);
    }

    public function test_deleting_a_member_disconnects_the_evidence_but_preserves_reviewed_files_on_hold(): void
    {
        $this->upload()->assertRedirect();
        $record = Media::sole();
        $submission = $this->submitProfile($this->member, 'tutor');
        $reviewer = $this->staffReviewer('tutor');
        $this->decideProfile($reviewer, $submission, 'approved');
        app(DeleteMemberAccount::class)->execute($this->member);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->artisan('media:prune')->assertSuccessful();

        $this->assertNull($record->refresh()->owner_id);
        Storage::disk('private-media')->assertExists($record->storage_key);
        $this->assertDatabaseHas('profile_decisions', ['submission_id' => $submission, 'decision' => 'approved']);
        $this->actingAs($reviewer)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('evidence.review', [$submission, $record->public_id]))->assertNotFound();
    }

    public function test_replacement_preserves_the_submitted_revision_even_after_pruning(): void
    {
        $this->upload()->assertRedirect();
        $old = Media::sole();
        $submission = $this->submitProfile($this->member, 'tutor');
        $staff = $this->staffReviewer('tutor');
        $this->decideProfile($staff, $submission, 'approved');
        $this->upload(UploadedFile::fake()->image('new.jpg'))->assertRedirect();
        $this->assertSame('retired', $old->refresh()->status);
        $this->assertDatabaseHas('profile_submissions', ['id' => $submission, 'status' => 'invalidated']);
        $this->getJson(route('evidence.show', $old->public_id))->assertNotFound();
        $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->get(route('evidence.review', [$submission, $old->public_id]))->assertNotFound();
        $this->artisan('media:prune')->assertSuccessful();
        $this->assertDatabaseCount('media', 2);
        Storage::disk('private-media')->assertExists($old->storage_key);
        try {
            DB::transaction(fn () => $old->delete());
            $this->fail('Reviewed evidence must remain on hold.');
        } catch (QueryException $e) {
            $this->assertSame('P0001', $e->getCode());
        }
    }
}
