<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AccountCategory;
use App\Models\User;
use App\Queries\ReferenceData;
use App\Support\Localization\Languages;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ReferenceDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferenceSeeder::class);
    }

    public function test_seeding_adds_only_missing_codes_preserves_edits_and_keeps_complete_translations(): void
    {
        DB::table('reference_values')->where('code', 'subjectPhysics')->update(['active' => false]);
        DB::table('reference_values')->where('code', 'gradeNine')->delete();
        $this->seed(ReferenceSeeder::class);
        $this->seed(ReferenceSeeder::class);
        $codes = array_merge(...array_values(ReferenceData::VALUES));
        $rows = DB::table('reference_values')->pluck('group_name', 'code');
        $this->assertEqualsCanonicalizing($codes, $rows->keys()->all());
        $this->assertDatabaseCount('reference_values', count($codes));
        $this->assertDatabaseHas('reference_values', ['code' => 'subjectPhysics', 'active' => false]);
        $this->assertDatabaseHas('reference_values', ['code' => 'gradeNine', 'active' => true]);
        $this->assertDatabaseCount('users', 0);
        foreach (ReferenceData::VALUES as $group => $items) {
            foreach ($items as $code) {
                $this->assertSame($group, $rows->get($code));
            }
        }
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $labels = require lang_path($locale.'/support.php');
            $this->assertEmpty(array_diff($codes, array_keys($labels)));
        }
    }

    public function test_review_queues_are_localized_idempotent_and_grant_no_access(): void
    {
        $codes = ['queueProfileApproval', 'queueTutorCredentials', 'queueVoluntaryOffers', 'queueCases'];
        $queues = DB::table('review_queues')->orderBy('id')->pluck('id', 'name');
        $this->assertEqualsCanonicalizing(['A', 'B', ...$codes], $queues->keys()->all());

        $this->seed(ReferenceSeeder::class);
        $this->assertSame($queues->all(), DB::table('review_queues')->orderBy('id')->pluck('id', 'name')->all());
        $this->assertDatabaseCount('review_records', 0);
        $this->assertDatabaseCount('staff_grants', 0);

        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $labels = require lang_path($locale.'/workspace.php');
            foreach ($codes as $code) {
                $this->assertNotEmpty(trim($labels[$code] ?? ''), $locale.'.'.$code);
                $this->assertNotSame($code, $labels[$code]);
            }
        }
    }

    public function test_search_filters_by_localized_label_and_category(): void
    {
        $refs = app(ReferenceData::class);
        $this->assertSame(['areaBahirDar'], array_column($refs->search('area', 'bAHiR'), 'code'));
        $this->assertSame([], $refs->search('unknown'));
        $this->assertSame([], $refs->search('grade', 'English'));
        app()->setLocale('am');
        $this->assertSame(['areaBahirDar'], array_column($refs->search('area', 'ባሕር'), 'code'));
        $this->assertSame(['subjectPhysics'], array_column($refs->search('subject', 'ፊዚክስ'), 'code'));
        $this->assertCount(4, $refs->search('grade'));
        $this->assertCount(7, $refs->search('subject'));
        $this->assertCount(6, $refs->search('teaching_language'));
    }

    public function test_saved_support_is_private_encrypted_optional_and_unrelated_to_appearance_or_language(): void
    {
        $this->get('/settings/support')->assertRedirectToRoute('login');
        $user = User::factory()->create(['locale' => 'so']);
        $this->actingAs($user)->withHeader('X-Preference-Scope', (string) $user->id);
        $this->get('/settings/support')->assertOk()->assertInertia(fn ($page) => $page
            ->where('choices', [])->has('options', 5)->where('messages.supportStepFree', __('support.supportStepFree', [], 'so')));
        $this->patch('/settings/support', ['accommodations' => ['supportPrint', 'supportStepFree']])
            ->assertSessionHasNoErrors()->assertRedirectToRoute('support.edit');
        $this->assertSame(['supportStepFree', 'supportPrint'], $user->refresh()->accommodations);
        $this->assertStringNotContainsString('supportStepFree', $user->getRawOriginal('accommodations'));
        $this->assertArrayNotHasKey('accommodations', $user->toArray());
        $this->assertNull($user->display_preferences);
        $this->assertSame('so', $user->locale);
        $this->get('/settings/support')->assertInertia(fn ($page) => $page->where('choices', $user->accommodations));
        foreach (['/dashboard', '/settings/profile', '/notifications'] as $url) {
            $this->get($url)->assertInertia(fn ($page) => $page->missing('choices')->missing('auth.user.accommodations'));
        }
        $other = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $this->actingAs($other)->get('/settings/support')->assertOk()->assertInertia(fn ($page) => $page->where('choices', []));
        $this->patchJson('/settings/support', ['accommodations' => ['supportText']])->assertConflict();
        $this->assertNull($other->refresh()->accommodations);
        $this->actingAs($user)->patch('/settings/support', ['accommodations' => []])->assertSessionHasNoErrors();
        $this->assertNull($user->refresh()->accommodations);
    }

    public function test_only_known_active_accommodations_can_be_added_and_inactive_choices_can_be_removed(): void
    {
        $user = User::factory()->create(['accommodations' => ['supportText']]);
        DB::table('reference_values')->whereIn('code', ['supportPrint', 'supportText'])->update(['active' => false]);
        $this->actingAs($user)->withHeader('X-Preference-Scope', (string) $user->id);
        $this->get('/settings/support')->assertInertia(fn ($page) => $page->has('options', 4)
            ->where('choices', ['supportText'])->where('options.2.active', false));
        foreach (['not-a-list', null, [1], [false], [['diagnosis']], ['unknown'], ['subjectMath'], ['supportPrint'],
            ['supportSign', 'supportSign'], ['note' => 'supportText']] as $invalid) {
            $this->patchJson('/settings/support', ['accommodations' => $invalid])->assertUnprocessable()
                ->assertJsonPath('errors.accommodations.0', __('support.supportInvalid'));
        }
        $this->patchJson('/settings/support', ['accommodations' => [], 'diagnosis' => 'unsolicited'])->assertUnprocessable();
        $this->assertSame(['supportText'], $user->refresh()->accommodations);
        $this->patch('/settings/support', ['accommodations' => ['supportText', 'supportSign']])->assertSessionHasNoErrors();
        $this->assertSame(['supportText', 'supportSign'], $user->refresh()->accommodations);
        $this->patch('/settings/support', ['accommodations' => ['supportSign']])->assertSessionHasNoErrors();
        $this->assertSame(['supportSign'], $user->refresh()->accommodations);
        $this->patchJson('/settings/support', ['accommodations' => ['supportText']])->assertUnprocessable();
    }
}
