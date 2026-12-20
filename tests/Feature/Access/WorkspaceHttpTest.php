<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Actions\Access\ManageGrants;
use App\Actions\Access\ManageRoles;
use App\Enums\AccountCategory;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\Access\Authority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class WorkspaceHttpTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $staff;

    private int $role;

    private int $queue;

    private int $other;

    private int $record;

    private int $grant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $this->staff = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Staff]);
        [$this->queue,$this->other] = DB::table('review_queues')->orderBy('name')->pluck('id')->all();
        $this->record = DB::table('review_records')->insertGetId(['queue_id' => $this->queue, 'title' => 'Eligible entry', 'consent' => true]);
        DB::table('review_records')->insert(['queue_id' => $this->other, 'title' => 'Unrelated entry', 'consent' => true]);
        $this->role = app(ManageRoles::class)->create($this->owner, 'Review', 'Review scoped records', ['reviews.view', 'reviews.review'], 'team');
        $this->grant = app(ManageGrants::class)->assign($this->owner, $this->staff->id, 0, $this->role, $this->queue, null, 'team', 0);
        $this->staff->refresh();
    }

    private function login(User $user): void
    {
        $this->actingAs($user->refresh())->withSession(['member_version' => $user->session_version, 'auth.password_confirmed_at' => now()->timestamp]);
    }

    public function test_grant_and_invitation_are_atomic_and_stale_versions_and_malformed_fields_fail_closed(): void
    {
        $this->login($this->owner);
        $payload = ['name' => 'New staff', 'mobile' => '0911250001', 'role_id' => $this->role, 'role_version' => 1, 'reason' => 'team'];
        $this->postJson('/owner/staff', $payload + ['queue_id' => 999999])->assertUnprocessable();
        $this->assertDatabaseCount('auth_challenges', 0);
        $this->assertDatabaseCount('sms_outbox_messages', 0);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseHas('access_events', ['action' => 'access.denied']);
        $this->post('/owner/staff', $payload + ['queue_id' => $this->queue])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('staff_grants', 2);
        $pending = User::where('name', 'New staff')->firstOrFail();
        $page = $this->get('/owner/staff/'.$pending->id)->assertOk()->inertiaProps();
        $this->assertSame('pending', $page['person']['status']);
        $this->assertNotNull($page['person']['expires']);
        $this->assertSame([], $page['grants'][0]['effective']);
        $this->assertStringNotContainsString($pending->mobile, json_encode($page));
        $this->postJson('/owner/roles/'.$this->role.'/archive', ['version' => 1, 'archive' => true, 'reason' => 'security'])->assertUnprocessable();
        $this->assertDatabaseHas('roles', ['id' => $this->role, 'archived_at' => null]);
        foreach ([['staff_id' => 1], ['category' => 'staff'], ['role_version' => 2, 'queue_id' => [$this->queue]], ['role_id' => null, 'queue_id' => 1], ['queue_id' => 1, 'record_id' => 2]] as $bad) {
            $this->postJson('/owner/staff/'.$this->staff->id.'/assign', $bad + ['version' => 1, 'reason' => 'team'])->assertUnprocessable();
        }
        $this->assertDatabaseCount('staff_grants', 2);
        $this->post('/owner/staff/'.$pending->id.'/status', ['version' => 1, 'operation' => 'cancel', 'reason' => 'team'])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('staff_grants')->whereNull('revoked_at')->count());
    }

    public function test_rejected_edits_and_invitation_pages_preserve_language_variants_and_history_encryption(): void
    {
        $this->get('/staff-invitation', ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])->assertOk()->assertJsonPath('encryptHistory', true);
        $this->login($this->owner);
        $this->from('/owner/roles')->post('/owner/roles', ['name' => 'Translated', 'description' => 'Example', 'reason' => 'security',
            'abilities' => ['reviews.view', 'reviews.view']])->assertSessionHasErrors('abilities');
        $messages = $this->get('/owner/roles')->assertOk()->inertiaProps('errorTranslations.abilities');
        foreach (['en', 'am', 'om', 'ti', 'so', 'aa'] as $locale) {
            $this->assertSame(__('governance.invalidScope', [], $locale), $messages[$locale]);
        }
        $this->postJson('/owner/staff/'.$this->staff->id.'/assign', ['role_id' => true, 'role_version' => 1, 'queue_id' => true, 'version' => 1, 'reason' => 'team'])->assertUnprocessable();
    }

    public function test_search_counts_navigation_scopes_and_protected_reads_are_consistent(): void
    {
        $this->login($this->staff);
        $this->get('/staff/reviews?queue='.$this->other)->assertNotFound();
        $this->get('/staff/reviews?q=Unrelated')->assertOk()->assertInertia(fn ($page) => $page->where('records.total', 0)->where('queues.0.count', 1));
        $this->get('/staff/reviews?q=%25')->assertOk()->assertInertia(fn ($page) => $page->where('records.total', 0));
        $this->get('/staff/reviews?q[]=test')->assertUnprocessable();
        $this->get('/staff/reviews/'.$this->record)->assertOk()->assertDontSee('Unrelated entry')
            ->assertInertia(fn ($page) => $page->where('record.canCheck', true)->missing('record.subject_id')->missing('record.assigned_to'));
        foreach (['/owner/staff', '/owner/roles', '/owner/audit', '/owner/queues', '/owner/permissions'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->login($this->owner);
        $this->get('/owner/queues')->assertOk()->assertDontSee('Eligible entry')->assertDontSee('Unrelated entry');
        $this->get('/staff/reviews/'.$this->record)->assertForbidden();
        $this->get('/owner/audit?q=denied&outcome=denied')->assertOk()->assertInertia(fn ($page) => $page->where('events.total', 6));
        $this->post('/owner/staff/'.$this->staff->id.'/revoke', ['version' => 1, 'grant_id' => $this->grant, 'reason' => 'security'])->assertSessionHasNoErrors();
        $this->login($this->staff);
        $this->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->where('workspace.canReview', false)->where('records.total', 0)->has('queues', 0));
        $this->post('/staff/reviews/'.$this->record.'/check')->assertNotFound();
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_page_queries_stay_bounded_across_rows_and_sensitive_fields_are_not_shared(): void
    {
        config(['ai.fake' => true, 'ai.assistant' => true]);
        $requests = [
            [$this->owner, '/dashboard'], [$this->owner, '/owner/staff'], [$this->owner, '/owner/staff/'.$this->staff->id],
            [$this->owner, '/owner/roles'], [$this->owner, '/owner/permissions'], [$this->owner, '/owner/queues'], [$this->owner, '/owner/audit'],
            [$this->staff, '/dashboard'], [$this->staff, '/staff/reviews'], [User::factory()->create(), '/dashboard'],
        ];
        DB::enableQueryLog();
        foreach ([1, 20] as $size) {
            if ($size === 20) {
                User::factory(19)->withTwoFactor()->create(['category' => AccountCategory::Staff]);
                DB::table('review_records')->insert(array_fill(0, 19, ['queue_id' => $this->queue, 'title' => 'Sample', 'consent' => true]));
            }
            foreach ($requests as [$actor,$path]) {
                $this->login($actor);
                DB::flushQueryLog();
                $response = $this->get($path, ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])->assertOk();
                $count = count(DB::getQueryLog());
                $bytes = strlen($response->getContent());
                foreach (['two_factor_secret', 'two_factor_recovery_codes', 'google_id_hash', 'remember_token', 'session_version', $actor->mobile] as $private) {
                    $response->assertDontSee($private, false);
                }
                $key = $actor->category->value.' '.$path;
                if ($size === 20) {
                    $this->assertLessThanOrEqual($baseline[$key] + 1, $count, $key);
                }
                $baseline[$key] = $count;
                $this->assertLessThan(24, $count, $key);
                $this->assertLessThan(120000, $bytes, $key);
                if (getenv('WORKSPACE_METRICS')) {
                    fwrite(STDERR, "$size $key $count queries $bytes bytes\n");
                }
            }
        }
        DB::flushQueryLog();
        $this->assertTrue(app(Authority::class)->canReview($this->staff));
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();
    }
}
