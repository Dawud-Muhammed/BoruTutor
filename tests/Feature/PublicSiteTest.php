<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Media\ChangeProfilePhoto;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Media;
use App\Models\User;
use App\Queries\ReferenceData;
use App\Support\Localization\Languages;
use Database\Seeders\PublicContentSeeder;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ReferenceSeeder::class, PublicContentSeeder::class]);
    }

    public function test_guest_homepage_shows_the_approved_copy_without_tutor_or_owner_data(): void
    {
        $this->get('/?fixtures=1&preview=1&revision=42')->assertOk()
            ->assertDontSee('Dawit Alemu')->assertDontSee('Sara Ahmed')->assertDontSee('Samuel Bekele')
            ->assertInertia(fn ($page) => $page->component('welcome')
                ->where('section', 'home')->where('preview', false)
                ->where('auth.user', null)->where('workspace', null)->where('unreadCount', 0)
                ->where('site.fields.name', 'BoruTutor')
                ->where('site.fields.eyebrow', 'TUTORING IN ETHIOPIA')
                ->where('site.fields.headline', 'Find your tutor.')
                ->where('site.fields.emphasis', 'Learn your way.')
                ->where('site.fields.description', 'Connect with verified tutors for online or in-person lessons across Ethiopia.')
                ->where('site.fields.email', '')->where('site.fields.phone', '')
                ->where('site.popular', ['subjectMath', 'subjectEnglish', 'subjectPhysics'])
                ->where('subjects', ReferenceData::VALUES['subject'])
                ->where('areas', ['areaBahirDar', 'areaNationwide'])
                ->missing('tutors')->missing('fixtures')->missing('draft')->missing('history')->missing('policy'));
    }

    public function test_all_public_pages_receive_the_selected_published_language_and_local_controls(): void
    {
        $sections = ['home', 'how-it-works', 'faq', 'about', 'contact', 'volunteer', 'find-work', 'courses-books'];
        foreach (Languages::SUPPORTED as $locale => $language) {
            $fields = require database_path('data/site/'.$locale.'.php');
            foreach ($sections as $section) {
                $path = $section === 'home' ? '/' : '/'.$section;
                $response = $this->get($path, ['Accept-Language' => $language['region']])
                    ->assertOk()->assertHeader('Content-Language', $locale)
                    ->assertInertia(fn ($page) => $page->component($section === 'home' ? 'welcome' : 'information')
                        ->where('section', $section)->where('locale', $locale)->where('preview', false)
                        ->where('messages.siteSearch', __('site.siteSearch', [], $locale))
                        ->where('messages.siteFaq', __('site.siteFaq', [], $locale)));

                $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
                $this->assertEquals([
                    'locale' => $locale, 'revision' => 1, 'fields' => $fields,
                    'popular' => ['subjectMath', 'subjectEnglish', 'subjectPhysics'],
                ], $response->inertiaProps('site'), $locale.' '.$path);
                if ($section === 'home') {
                    $this->assertSame(__('support.subjectMath', [], $locale), $response->inertiaProps('messages.subjectMath'));
                    $this->assertSame(__('support.areaNationwide', [], $locale), $response->inertiaProps('messages.areaNationwide'));
                } else {
                    $response->assertInertia(fn ($page) => $page->missing('subjects')->missing('areas'));
                }
            }
        }
    }

    public function test_search_choices_follow_active_reference_records(): void
    {
        DB::table('reference_values')->whereIn('code', ['subjectPhysics', 'areaBahirDar'])->update(['active' => false]);
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->where('subjects', ['subjectMath', 'subjectEnglish', 'subjectChemistry', 'subjectBiology', 'subjectHistory', 'subjectGeography'])
            ->where('areas', ['areaNationwide']));
    }

    public function test_homepage_scopes_the_private_photo_notification_and_language_to_the_member(): void
    {
        $disk = Storage::fake('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('photos'));
        $member = User::factory()->create(['locale' => 'am', 'accommodations' => ['supportPrint']]);
        app(ChangeProfilePhoto::class)->replace($member, 0, UploadedFile::fake()->image('portrait.png', 120, 96));
        Queue::connection('database')->pop()->fire();
        $photo = Media::sole();

        $this->get('/')->assertOk()->assertDontSee($photo->public_id)->assertDontSee($member->email);
        $this->actingAs($member->refresh())->get('/', ['Accept-Language' => 'en'])->assertOk()
            ->assertDontSee($photo->storage_key)->assertDontSee($member->mobile)
            ->assertInertia(fn ($page) => $page->where('site.locale', 'am')->where('workspace.category', 'member')
                ->where('auth.user.photo', route('photo.show', $photo->public_id, false))
                ->where('unreadCount', 1)->missing('choices')->missing('auth.user.accommodations'));

        $other = User::factory()->create(['locale' => 'so']);
        $this->actingAs($other)->get('/')->assertOk()->assertDontSee($photo->public_id)->assertDontSee($member->email)
            ->assertInertia(fn ($page) => $page->where('site.locale', 'so')
                ->where('auth.user.photo', null)->where('unreadCount', 0));
    }

    public function test_guest_homepage_avoids_duplicate_queries_and_unbounded_payload_growth(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->get('/', [
                'X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
            ])->assertOk();
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }

        $count = count($queries);
        $bytes = strlen($response->getContent());
        $this->assertLessThanOrEqual(5, $count);
        $this->assertCount($count, array_unique(array_map(fn ($query) => serialize([$query['query'], $query['bindings']]), $queries)));
        $this->assertLessThan(60000, $bytes);
        if (getenv('WORKSPACE_METRICS')) {
            fwrite(STDERR, "guest / $count queries $bytes bytes\n");
        }
    }
}
