<?php

declare(strict_types=1);

namespace Tests\Feature\Assistant;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ConversationTest extends AssistantCase
{
    public function test_guests_members_and_stale_tabs_cannot_cross_history_boundaries(): void
    {
        $scope = $this->viewer();
        $guest = $this->completed('Please show navigation');
        $id = $guest['conversation'];
        $this->assertContains('/register', array_column($guest['message']['links'], 'url'));
        $this->assertNotContains('/settings/profile', array_column($guest['message']['links'], 'url'));
        $this->getJson('/assistant/'.$id)->assertOk()->assertJsonCount(2, 'messages')->assertJsonPath('messages.0.text', 'Please show navigation');
        $this->assertNotSame('Please show navigation', DB::table('assistant_conversations')->value('title'));
        $this->assertStringNotContainsString('Please show navigation', DB::table('assistant_messages')->oldest('id')->value('content'));
        $this->assertNotSame($scope, $this->viewer());
        $this->getJson('/assistant', ['X-AI-Scope' => $scope])->assertConflict();
        $this->getJson('/assistant/'.$id)->assertNotFound();

        $first = User::factory()->create();
        $memberScope = $this->viewer($first);
        $this->getJson('/assistant')->assertExactJson(['conversations' => []]);
        $this->postJson('/assistant/messages', $this->payload('Follow up', $id))->assertNotFound();
        $member = $this->completed('Show navigation');
        $this->assertContains('/settings/security', array_column($member['message']['links'], 'url'));
        $this->assertNotContains('/register', array_column($member['message']['links'], 'url'));
        $other = User::factory()->create();
        $this->viewer($other);
        $this->getJson('/assistant', ['X-AI-Scope' => $memberScope])->assertConflict();
        $this->getJson('/assistant/'.$member['conversation'])->assertNotFound();
        $this->deleteJson('/assistant/'.$member['conversation'])->assertNotFound();
        $this->postJson('/assistant/messages', $this->payload('Follow up', $member['conversation']))->assertNotFound();
        $this->deleteJson('/assistant')->assertNoContent();
        $this->assertDatabaseCount('assistant_conversations', 2);
        $this->viewer($first);
        $this->getJson('/assistant')->assertJsonCount(1, 'conversations')->assertJsonPath('conversations.0.title', 'Show navigation');
        $this->deleteJson('/assistant/'.$member['conversation'])->assertNoContent();
        $this->assertDatabaseCount('assistant_messages', 2);
        $this->assertDatabaseCount('assistant_executions', 1);
        $this->completed('Other thread');
        $this->completed('Another thread');
        $this->getJson('/assistant')->assertJsonCount(2, 'conversations');
        $this->deleteJson('/assistant')->assertNoContent();
        $this->assertDatabaseCount('assistant_conversations', 1);
    }

    public function test_expired_threads_and_revoked_sessions_cannot_supply_model_context(): void
    {
        $member = User::factory()->create();
        $this->viewer($member);
        $revoked = $this->completed('Earlier settings question')['conversation'];
        $member->increment('session_version');
        $this->withSession(['member_version' => 1]);
        $this->viewer($member);
        $this->getJson('/assistant/'.$revoked)->assertNotFound();
        $current = $this->completed('A different question')['conversation'];
        $this->travel(15)->days();
        $this->getJson('/assistant')->assertJsonCount(0, 'conversations');
        $this->postJson('/assistant/messages', $this->payload('Continue', $current))->assertNotFound();
        $this->assertDatabaseCount('ai_usage', 2);
    }

    public function test_duplicate_disabled_oversized_and_forged_requests_cannot_create_records(): void
    {
        $this->viewer();
        $payload = $this->payload('Help');
        foreach ([['message' => str_repeat('x', 1201)], ['message' => []], ['user_id' => 4], ['account' => 3], ['requestId' => 'no'], ['conversation' => 'no']] as $invalid) {
            $this->postJson('/assistant/messages', $invalid + $payload)->assertUnprocessable();
        }
        $this->postJson('/assistant/messages', ['locale' => 'ti'] + $payload)->assertConflict();
        $this->postJson('/assistant/messages', $payload, ['X-AI-Scope' => 'bad'])->assertConflict();
        config(['ai.assistant' => false]);
        $this->postJson('/assistant/messages', $payload)->assertNotFound();
        config(['ai.assistant' => true]);
        $this->assertDatabaseCount('ai_usage', 0);
        $this->completed('Help', null, $payload);
        $this->assertSame('duplicate', $this->stream('Help', null, $payload)['reason']);
        $this->assertDatabaseCount('assistant_conversations', 1);
        $this->assertDatabaseCount('ai_usage', 1);
        config(['ai.guest_limit.assistant' => 1]);
        $this->assertSame('limit', $this->stream('Other question')['reason']);
        $this->assertDatabaseCount('assistant_messages', 2);
    }

    public function test_direct_confirmation_requires_member_authentication(): void
    {
        $this->viewer();
        $this->postJson('/assistant/confirm/'.Str::uuid(), [])->assertUnauthorized();
        $this->assertSame('unsafe', $this->stream('dark mode')['reason']);
        $this->assertDatabaseCount('assistant_executions', 0);
    }
}
