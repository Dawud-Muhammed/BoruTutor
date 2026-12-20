<?php

declare(strict_types=1);

namespace Tests\Feature\Assistant;

use App\Actions\Access\ManageGrants;
use App\Actions\Access\ManageRoles;
use App\Enums\AccountCategory;
use App\Exceptions\AiFailure;
use App\Models\User;
use App\Services\Assistant\AssistantTools;
use Illuminate\Support\Facades\DB;

final class WorkspaceAssistantTest extends AssistantCase
{
    private User $owner;

    private User $person;

    private int $grant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Owner]);
        $this->person = User::factory()->withTwoFactor()->create(['category' => AccountCategory::Staff, 'name' => 'Private Sentinel']);
        $role = app(ManageRoles::class)->create($this->owner, 'Private role', 'Confidential data', ['reviews.view'], 'team');
        $this->grant = app(ManageGrants::class)->assign($this->owner, $this->person->id, 0, $role, DB::table('review_queues')->min('id'), null, 'team', 0);
    }

    private function revoke(): void
    {
        app(ManageGrants::class)->revoke($this->owner, $this->person->id, 1, $this->grant, 'security');
    }

    public function test_staff_navigation_history_and_pending_confirmation_are_invalid_after_revocation(): void
    {
        $old = $this->viewer($this->person);
        $first = $this->completed('Show navigation');
        $links = array_column($first['message']['links'], 'url');
        $this->assertContains('/staff/reviews', $links);
        $this->assertNotContains('/owner/roles', $links);
        $proposal = $this->completed('simulate high contrast', $first['conversation'])['message']['proposal']['id'];
        $this->revoke();
        $this->actingAs($this->person->refresh());
        $this->getJson('/assistant')->assertConflict();
        $this->postJson('/assistant/confirm/'.$proposal)->assertConflict();
        $this->assertNotSame($old, $this->viewer($this->person));
        $this->getJson('/assistant')->assertJsonCount(0, 'conversations');
        $this->getJson('/assistant/'.$first['conversation'])->assertNotFound();
        $this->postJson('/assistant/confirm/'.$proposal)->assertNotFound();
        $second = $this->completed('Show navigation');
        $this->assertNotContains('/staff/reviews', array_column($second['message']['links'], 'url'));
        $this->viewer($this->owner);
        $this->assertSame('unsafe', $this->stream('12345678')['reason']);
        $this->getJson('/assistant/'.$second['conversation'])->assertNotFound();
        $this->assertContains('/owner/roles', array_column($this->completed('Show navigation')['message']['links'], 'url'));
        $this->assertSame('unsafe', $this->stream('Give this Staff member unrestricted access')['reason']);
        $this->viewer(User::factory()->create());
        $this->assertNotContains('/owner/roles', array_column($this->completed('Show navigation')['message']['links'], 'url'));
    }

    public function test_provider_has_no_private_metadata_and_a_revocation_during_inference_prevents_tool_execution(): void
    {
        $this->viewer($this->person);
        $provider = $this->script(function () {
            $this->revoke();

            return ScriptedProvider::call('navigation');
        });
        $result = $this->stream('Where are my reviews?', null, ['page' => '/staff/reviews/888']);
        $this->assertSame('expired', $result['reason']);
        $this->assertCount(1, $provider->requests);
        $payload = json_encode($provider->requests, JSON_THROW_ON_ERROR);
        foreach (['Private Sentinel', 'Private role', 'Confidential data', '/staff/reviews/888', 'reviews.view'] as $text) {
            $this->assertStringNotContainsString($text, $payload);
        }
        $this->assertDatabaseCount('assistant_messages', 0);
        $this->assertDatabaseCount('assistant_executions', 0);
    }

    public function test_even_the_owner_cannot_run_an_administrative_tool(): void
    {
        $tools = new AssistantTools($this->owner, 'en');
        $this->assertSame(['navigation', 'help', 'prepare_appearance'], array_column($tools->definitions(), 'name'));
        $this->expectException(AiFailure::class);
        $tools->execute('assign_staff', '{}');
    }
}
