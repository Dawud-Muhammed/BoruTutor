<?php

declare(strict_types=1);

namespace Tests\Feature\Assistant;

use App\Models\User;

final class ConfirmationTest extends AssistantCase
{
    public function test_cancel_survives_reopening_the_conversation_and_blocks_confirmation_in_other_tabs(): void
    {
        $member = User::factory()->create();
        $this->viewer($member);
        $reply = $this->completed('dark mode');
        $path = '/assistant/confirm/'.$reply['message']['proposal']['id'];
        $this->viewer(User::factory()->create());
        $this->deleteJson($path)->assertNotFound();
        $this->viewer($member);
        $this->deleteJson($path)->assertNoContent();
        $this->deleteJson($path)->assertNoContent();
        $this->getJson('/assistant/'.$reply['conversation'])->assertOk()->assertJsonMissingPath('messages.1.proposal');
        $this->postJson($path, [])->assertConflict();
        $this->assertSame(0, $member->refresh()->display_revision);
    }

    public function test_only_the_owner_can_confirm_the_exact_change_once_through_the_control(): void
    {
        $actor = User::factory()->create();
        $this->viewer($actor);
        $reply = $this->completed('Please switch to dark mode');
        $proposal = $reply['message']['proposal'];
        $this->assertSame('dark', $proposal['appearance']);
        $path = '/assistant/confirm/'.$proposal['id'];
        $this->completed('Yes', $reply['conversation']);
        $this->postJson($path, ['appearance' => 'light'])->assertUnprocessable();
        $this->assertNull($actor->refresh()->display_preferences);
        $this->viewer(User::factory()->create());
        $this->postJson($path, [])->assertNotFound();
        $this->viewer($actor);
        $this->getJson('/assistant/'.$reply['conversation'])->assertJsonPath('messages.1.proposal.id', $proposal['id']);
        $this->postJson($path, [])->assertOk()->assertJsonPath('preferences.appearance', 'dark');
        $this->assertSame('dark', $actor->refresh()->display_preferences['appearance']);
        $this->postJson($path, [])->assertConflict();
        $this->assertSame(1, $actor->refresh()->display_revision);
        $this->getJson('/assistant/'.$reply['conversation'])->assertJsonMissingPath('messages.1.proposal')
            ->assertJsonPath('messages.1.text', $reply['message']['text']."\n".__('common.themeChanged', ['theme' => __('common.dark')]));
    }

    public function test_deactivation_blocks_stale_confirmation_and_still_allows_cancellation(): void
    {
        $member = User::factory()->create();
        $this->viewer($member);
        $reply = $this->completed('dark mode');
        $path = '/assistant/confirm/'.$reply['message']['proposal']['id'];
        config(['ai.fake' => false]);
        $this->postJson($path, [])->assertConflict();
        $this->deleteJson($path)->assertNoContent();
        $this->assertSame(0, $member->refresh()->display_revision);
        $this->assertDatabaseCount('ai_usage', 2);
    }

    public function test_stale_expired_deleted_and_superseded_proposals_cannot_run(): void
    {
        $actor = User::factory()->create();
        $this->viewer($actor);
        $stale = $this->completed('dark mode')['message']['proposal']['id'];
        foreach ([true, false] as $contrast) {
            $this->patchJson('/preferences', compact('contrast'), ['X-Preference-Scope' => (string) $actor->id])->assertOk();
        }
        $this->postJson('/assistant/confirm/'.$stale, [])->assertConflict();
        $deleted = $this->completed('dark mode');
        $this->deleteJson('/assistant/'.$deleted['conversation'])->assertNoContent();
        $this->postJson('/assistant/confirm/'.$deleted['message']['proposal']['id'], [])->assertNotFound();
        $old = $this->completed('dark mode')['message']['proposal']['id'];
        $this->travel(6)->minutes();
        $this->postJson('/assistant/confirm/'.$old, [])->assertConflict();
        $first = $this->completed('dark mode')['message']['proposal']['id'];
        $second = $this->completed('dark mode')['message']['proposal']['id'];
        $this->postJson('/assistant/confirm/'.$first, [])->assertOk();
        $this->postJson('/assistant/confirm/'.$second, [])->assertConflict();
        $this->assertSame(3, $actor->refresh()->display_revision);
    }
}
