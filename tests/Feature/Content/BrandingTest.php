<?php

declare(strict_types=1);

namespace Tests\Feature\Content;

use App\Actions\Content\ManageBranding;
use App\Actions\Content\ManagePublicContent;
use App\Actions\Media\ChangeProfilePhoto;
use App\Enums\AccountCategory;
use App\Models\BrandingRevision;
use App\Models\Media;
use App\Models\PublicContentRevision;
use App\Models\User;
use App\Queries\PublishedContent;
use Database\Seeders\PublicContentSeeder;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class BrandingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private-media');
        $this->seed([ReferenceSeeder::class, PublicContentSeeder::class]);
        $this->owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
    }

    private function login(User $actor, bool $recent = true): void
    {
        $this->actingAs($actor)->withSession([
            'member_version' => $actor->session_version, 'auth.password_confirmed_at' => $recent ? now()->timestamp : 0,
        ]);
    }

    private function upload(int $version, string $slot): array
    {
        return ['version' => $version, 'slot' => $slot, 'asset' => UploadedFile::fake()->image('fictional.png', 600, 500)];
    }

    public function test_cms_01_09_12_draft_is_private_then_published_across_layouts_and_restored_by_version(): void
    {
        $this->get('/')->assertOk()->assertSee('href="/favicon.svg"', false)
            ->assertInertia(fn ($p) => $p->where('branding.version', 0)->missing('brandingEditor'));
        $this->assertDatabaseCount('public_content_revisions', 6);
        $this->login($this->owner);
        foreach (['logo', 'favicon', 'hero', 'darkLogo', 'darkHero'] as $version => $slot) {
            $this->post('/owner/branding/draft', $this->upload($version, $slot))->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->get('/owner/content')->assertInertia(fn ($p) => $p->where('brandingEditor.hasDraft', true)->where('brandingEditor.version', 5));
        $english = PublicContentRevision::where('locale', 'en')->sole();
        $this->get('/owner/content/'.$english->id.'/preview?branding=5')->assertOk()
            ->assertInertia(fn ($p) => $p->where('branding.assets.hero', '/owner/branding/5/hero'));
        $this->get('/owner/branding/5/logo')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/brand/5/logo')->assertNotFound();
        $this->get('/?branding=5')->assertInertia(fn ($p) => $p->where('branding.version', 0));
        $this->postJson('/owner/branding/publish', ['version' => 4, 'reason' => 'other'])->assertJsonValidationErrors('version');
        $this->post('/owner/branding/publish', ['version' => 5, 'reason' => 'other'])->assertSessionHasNoErrors();
        $first = BrandingRevision::sole();
        $this->assertSame(6, $first->version);
        foreach (['/', '/about', '/dashboard'] as $route) {
            $this->get($route)->assertOk()->assertSee('href="/brand/6/favicon"', false)
                ->assertInertia(fn ($p) => $p->where('branding.assets.logo', '/brand/6/logo')
                    ->where('branding.assets.dark_hero', '/brand/6/dark_hero')->missing('branding.creator_id')->missing('brandingEditor'));
        }
        foreach (['favicon_small' => 32, 'favicon' => 64, 'logo' => 256, 'hero_small' => 480, 'hero' => 1374, 'hero_png' => 1374] as $key => $width) {
            $image = $this->get('/brand/6/'.$key)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $size = getimagesizefromstring($image->getContent());
            $this->assertSame($width, $size[0]);
            $this->assertSame($size['mime'], $image->headers->get('Content-Type'));
        }

        $this->post('/owner/branding/restore', ['version' => 6, 'source' => 0, 'reason' => 'correction'])->assertSessionHasNoErrors();
        $this->get('/')->assertSee('href="/favicon.svg"', false)->assertInertia(fn ($p) => $p->where('branding.assets', []));
        $this->artisan('media:prune')->assertExitCode(0);
        $this->get('/brand/6/hero')->assertOk();
        $this->post('/owner/branding/restore', ['version' => 7, 'source' => $first->id, 'reason' => 'other'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('branding_revisions', ['version' => 8, 'restored_from' => $first->id]);
        $this->assertDatabaseCount('branding_revisions', 3);
        $this->assertDatabaseCount('media', 10);
        $this->assertDatabaseHas('access_events', ['action' => 'branding.restored', 'target' => 'branding']);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get('/login')->assertOk()->assertInertia(fn ($p) => $p->where('branding.assets.logo', '/brand/8/logo'));
        $this->get('/missing-brand-page')->assertNotFound()->assertSee('/brand/8/logo', false);
    }

    public function test_cms_10_14_unrelated_media_never_enters_branding_and_non_owners_cannot_manage_assets(): void
    {
        $this->get('/owner/branding/1/logo')->assertRedirect();
        $member = User::factory()->create();
        app(ChangeProfilePhoto::class)->replace($member, 0, UploadedFile::fake()->image('private.png'));
        $photo = Media::sole();
        $staff = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Staff]);
        foreach ([$member, $staff] as $actor) {
            $this->login($actor);
            $this->postJson('/owner/branding/draft', ['media' => $photo->public_id])->assertForbidden();
            $this->postJson('/owner/branding/publish', ['version' => 1, 'reason' => 'other'])->assertForbidden();
            $this->getJson('/owner/branding/1/logo')->assertForbidden();
        }
        $this->login($this->owner, false);
        $this->postJson('/owner/branding/draft', [])->assertStatus(423);
        $this->login($this->owner);
        $this->post('/owner/branding/draft', $this->upload(0, 'logo') + ['media' => $photo->public_id])->assertSessionHasErrors('brand');
        $this->get('/brand/1/'.$photo->public_id)->assertNotFound();
        $this->get('/brand/9999999999/logo')->assertNotFound();
        $this->assertDatabaseCount('branding_revisions', 0);
        $this->assertSame($photo->public_id, $member->refresh()->photo_uuid);
        Storage::disk('private-media')->assertExists($photo->storage_key);
    }

    public function test_cms_11_corrupt_or_untrusted_uploads_and_lost_files_preserve_published_logo(): void
    {
        $this->login($this->owner);
        $action = app(ManageBranding::class);
        $action->draft($this->owner, 0, 'logo', UploadedFile::fake()->image('book.png', 256, 256));
        $action->publish($this->owner, 1, 'team');
        foreach ([
            UploadedFile::fake()->createWithContent('script.svg', '<svg><script/></svg>'),
            UploadedFile::fake()->createWithContent('fake.jpg', 'not a jpeg'),
            UploadedFile::fake()->image('small.png', 15, 15),
        ] as $invalid) {
            $this->post('/owner/branding/draft', ['version' => 2, 'slot' => 'logo', 'asset' => $invalid])->assertSessionHasErrors('brand');
        }
        $draft = $action->draft($this->owner, 2, 'logo', UploadedFile::fake()->image('test.png', 128, 128));
        $missing = Media::where('public_id', $draft->assets()['logo'])->sole();
        Storage::disk('private-media')->delete($missing->storage_key);
        $this->postJson('/owner/branding/publish', ['version' => 3, 'reason' => 'team'])->assertJsonValidationErrors('brand');
        $this->get('/')->assertInertia(fn ($p) => $p->where('branding.assets.logo', '/brand/2/logo'));
        $this->get('/brand/2/logo')->assertOk();
        $this->post('/owner/branding/discard', ['version' => 3, 'reason' => 'other'])->assertSessionHasNoErrors();
        $this->artisan('media:prune')->assertExitCode(0);
        $this->assertDatabaseCount('media', 1);
        $this->get('/brand/2/logo')->assertOk();
    }

    public function test_cms_13_brand_name_and_alt_text_are_localized_without_changing_authority_or_commissions(): void
    {
        $fields = ['name' => 'Study Green', 'logoAlt' => 'Open book'] + PublishedContent::initial('en');
        $content = app(ManagePublicContent::class);
        $draft = $content->draft($this->owner, 'en', 1, $fields, []);
        $this->get('/register')->assertInertia(fn ($p) => $p->where('branding.name', 'BoruTutor'));
        $content->publish($this->owner, 'en', $draft->version, 'other');
        $this->get('/register')->assertInertia(fn ($p) => $p->where('branding.name', 'Study Green')->where('branding.logoAlt', 'Open book'));
        $this->get('/register', ['Accept-Language' => 'am'])->assertInertia(fn ($p) => $p->where('branding.name', PublishedContent::initial('am')['name']));
        $this->postJson(route('language.update'), ['locale' => 'en'])->assertOk()
            ->assertJsonPath('identity.name', 'Study Green')->assertJsonPath('identity.logoAlt', 'Open book')->assertJsonMissingPath('identity.fields');
        $this->assertDatabaseCount('tutoring_commission_policies', 0);
        $this->assertSame(AccountCategory::Owner, $this->owner->refresh()->category);
        $this->assertSame(0, DB::table('staff_grants')->count());
    }
}
