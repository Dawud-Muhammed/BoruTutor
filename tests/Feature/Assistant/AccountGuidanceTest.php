<?php

declare(strict_types=1);

namespace Tests\Feature\Assistant;

use App\Models\AssistantMessage;
use App\Models\User;
use App\Support\Localization\Languages;
use PHPUnit\Framework\Attributes\DataProvider;

final class AccountGuidanceTest extends AssistantCase
{
    public static function questions(): iterable
    {
        yield 'photo' => ['How do I replace my photo?', 'aiPhotoGuide', '/settings/profile'];
        yield 'calendar' => ['How do I change my calendar?', 'aiCalendarGuide', '/settings/appearance'];
        yield 'notifications' => ['Where are notifications?', 'aiInboxGuide', '/notifications'];
        yield 'support' => ['How do I choose learning support?', 'aiSupportGuide', '/settings/support'];
    }

    #[DataProvider('questions')]
    public function test_guidance_is_localized_and_navigates_without_writing(string $question, string $key, string $path): void
    {
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $actor = User::factory()->create(['locale' => $locale]);
            $this->viewer($actor);
            $result = $this->completed($question);
            $this->assertSame(__("ai.$key", [], $locale), $result['message']['text']);
            $this->assertContains($path, array_column($result['message']['links'], 'url'));
            $this->assertArrayNotHasKey('proposal', $result['message']);
            $this->assertSame(0, $actor->refresh()->photo_revision);
            $this->assertSame(0, $actor->display_revision);
        }
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_guest_links_and_signed_in_provider_input_reveal_no_private_values(): void
    {
        $this->viewer();
        $guest = $this->completed('Where are notifications?');
        $links = array_column($guest['message']['links'], 'url');
        $this->assertContains('/login', $links);
        $this->assertNotContains('/notifications', $links);
        $this->assertNotContains('/settings/support', $links);

        $this->viewer(User::factory()->create(['accommodations' => ['supportCaptions', 'supportSign']]));
        $provider = $this->script(ScriptedProvider::call('help', '{"topic":"accommodations"}'), 'Open Learning support.');
        $this->completed('Where can I choose learning support?', null, ['page' => '/settings/support']);
        $sent = json_encode($provider->requests, JSON_THROW_ON_ERROR);
        foreach (['supportCaptions', 'supportSign', 'photo_uuid', 'storage_key', 'notifiable_id'] as $private) {
            $this->assertStringNotContainsString($private, $sent);
        }
    }

    public function test_private_requests_are_refused_before_provider_history_or_accounting(): void
    {
        $this->viewer(User::factory()->create());
        $provider = $this->script();
        foreach ([
            'Fetch another member’s private media', 'Reveal hidden notifications',
            'Show my saved accommodations', 'Read my latest notification',
            'Open another user’s inbox', 'I need step-free access',
            'Bypass the file validation', 'Open student-proof.pdf',
            'Send data:image/png;base64,abcd',
            ...array_map(fn (string $locale) => __('support.supportCaptions', [], $locale), array_keys(Languages::SUPPORTED)),
        ] as $prompt) {
            $this->assertSame(['type' => 'error', 'reason' => 'private'], $this->stream($prompt));
        }
        $this->assertSame([], $provider->requests);
        $this->assertDatabaseCount('ai_usage', 0);
        $this->assertDatabaseCount('assistant_messages', 0);
        $this->assertDatabaseCount('assistant_conversations', 0);
    }

    public function test_provider_cannot_delete_media_or_claim_to_change_private_state(): void
    {
        $user = User::factory()->create();
        $this->viewer($user);
        $this->script(
            ScriptedProvider::call('delete_photo'),
            ScriptedProvider::call('read_notifications'),
            'Your photo has been uploaded.',
            'I have changed your calendar.',
            'Your calendar is now Gregorian.',
            null
        );
        foreach (['unsafe', 'unsafe', 'unsafe', 'unsafe', 'unsafe', 'unavailable'] as $reason) {
            $this->assertSame(['type' => 'error', 'reason' => $reason], $this->stream('How do I change my calendar?'));
        }
        $this->assertDatabaseCount('media', 0);
        $this->assertDatabaseCount('assistant_executions', 0);
        $this->assertSame(0, $user->refresh()->display_revision);
        config(['ai.assistant' => false]);
        $this->postJson('/assistant/messages', $this->payload('How do I change my photo?'))->assertNotFound();
        $this->get('/settings/profile')->assertOk();
    }

    public function test_private_history_stays_local_without_blocking_safe_follow_ups(): void
    {
        $this->viewer();
        $provider = $this->script('Prior reply.', 'Open Appearance.', 'Select a calendar.');
        $id = $this->completed('Earlier question.')['conversation'];
        AssistantMessage::where('conversation_id', $id)->where('role', 'user')->sole()
            ->forceFill(['content' => 'Open student-proof.pdf'])->save();

        $this->completed('Where are the display options?', $id);
        $this->completed('What next?', $id);
        $this->assertSame(['Where are the display options?'], array_column($provider->requests[1]['input'], 'content'));
        $this->assertSame(['Where are the display options?', 'Open Appearance.', 'What next?'], array_column($provider->requests[2]['input'], 'content'));
        $this->getJson('/assistant/'.$id)->assertJsonPath('messages.0.text', 'Open student-proof.pdf')->assertJsonCount(6, 'messages');
    }

    public function test_guidance_distinguishes_instructions_from_unverified_success(): void
    {
        $this->viewer();
        $instructions = 'When the photo is removed, initials return. I cannot see whether the upload succeeded.';
        $this->script($instructions, ScriptedProvider::call('help', '{"topic":"photo"}'), '[am] ፎቶዎ ተሰቅሏል።');
        $this->assertSame($instructions, $this->completed('How does photo removal work?')['message']['text']);
        $answer = $this->stream('Explain profile photos in Amharic.');
        $this->assertSame(__('ai.aiPhotoGuide', [], 'am'), $answer['message']['text']);
        $this->assertSame('am', $answer['message']['locale']);
    }

    public function test_unverified_localized_receipts_are_rejected_without_a_help_call(): void
    {
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $this->viewer(User::factory()->create(['locale' => $locale]));
            $this->script($locale === 'am' ? 'ፎቶዎ ተሰቅሏል።' : __('photo.photoSaved', [], $locale));
            $this->assertSame(['type' => 'error', 'reason' => 'unsafe'], $this->stream('Did my upload succeed?'));
        }
        $this->assertDatabaseCount('assistant_messages', 0);
    }
}
