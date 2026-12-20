<?php

declare(strict_types=1);

namespace Tests\Feature\Assistant;

use App\Data\DisplayPreferences;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;

final class DisplayProposalTest extends AssistantCase
{
    public static function settings(): iterable
    {
        yield 'default to 125%' => ['simulate larger text', 'text125', [], ['textSize' => 125]];
        yield 'preserve contrast' => ['simulate larger text', 'text150', ['textSize' => 125, 'contrast' => true], ['textSize' => 150]];
        yield 'increase to 175%' => ['simulate larger text', 'text175', ['textSize' => 150], ['textSize' => 175]];
        yield 'maximum size' => ['simulate larger text', 'text200', ['textSize' => 175], ['textSize' => 200]];
        yield 'contrast' => ['simulate high contrast', 'contrast', ['textSize' => 175], ['contrast' => true]];
        yield 'motion' => ['simulate reduced motion', 'reducedMotion', ['appearance' => 'dark'], ['reducedMotion' => true]];
        yield 'defaults' => ['simulate defaults', 'resetPreferences', ['appearance' => 'dark', 'textSize' => 200, 'contrast' => true, 'simplified' => true], DisplayPreferences::DEFAULTS];
        yield 'reset preserves calendar' => ['simulate defaults', 'resetPreferences', ['appearance' => 'dark', 'calendar' => 'ethiopian'], DisplayPreferences::READING_DEFAULTS];
    }

    #[DataProvider('settings')]
    public function test_confirmation_applies_only_the_displayed_preference_and_records_the_result(string $prompt, string $target, array $initial, array $changes): void
    {
        $actor = User::factory()->create(['display_preferences' => $initial]);
        $this->viewer($actor);
        $reply = $this->completed($prompt);
        $proposal = $reply['message']['proposal'];
        $this->assertSame($target, $proposal['appearance']);
        $this->getJson('/assistant/'.$reply['conversation'])->assertJsonPath('messages.1.proposal', $proposal);
        $path = '/assistant/confirm/'.$proposal['id'];
        $this->postJson($path, ['appearance' => $target])->assertUnprocessable();
        $this->assertSame(0, $actor->refresh()->display_revision);
        $expected = array_replace(DisplayPreferences::DEFAULTS, $initial, $changes);
        $this->postJson($path, [])->assertOk()->assertExactJson(['preferences' => $expected]);
        $this->assertSame($expected, DisplayPreferences::member($actor->refresh()));
        $this->assertSame(1, $actor->display_revision);
        $this->postJson($path, [])->assertConflict();
        $this->viewer($actor);
        $this->getJson('/assistant/'.$reply['conversation'])->assertJsonMissingPath('messages.1.proposal')
            ->assertSeeText(__('common.preferencesSaved', [], $this->locale));
    }

    public function test_maximum_text_size_has_no_larger_proposal(): void
    {
        $member = User::factory()->create(['display_preferences' => ['textSize' => 200]]);
        $this->viewer($member);
        $provider = $this->script(ScriptedProvider::call('prepare_appearance', '{"appearance":"larger"}'), 'No larger size is available.');
        $reply = $this->completed('Increase text size.');
        $this->assertArrayNotHasKey('proposal', $reply['message']);
        $this->assertSame('{"requires_confirmation":false}', $provider->requests[1]['input'][2]['output']);
        $this->assertDatabaseCount('assistant_executions', 0);
        $this->assertSame(0, $member->refresh()->display_revision);
    }

    public function test_follow_up_sees_the_save_but_only_the_member_sees_the_resolved_value(): void
    {
        $member = User::factory()->create(['display_preferences' => ['textSize' => 150]]);
        $this->viewer($member);
        $provider = $this->script(
            ScriptedProvider::call('prepare_appearance', '{"appearance":"larger"}'),
            'Review the requested change.', 'Any other questions?',
        );
        $reply = $this->completed('Make the text larger.');
        $this->postJson('/assistant/confirm/'.$reply['message']['proposal']['id'], [])->assertOk();
        $this->completed('What else can I do?', $reply['conversation']);
        $context = $provider->requests[2]['input'][1]['content'];
        $this->assertStringContainsString(__('common.preferencesSaved'), $context);
        $this->assertStringNotContainsString('175', $context);
        $this->getJson('/assistant/'.$reply['conversation'])->assertSeeText('175%');
    }

    public function test_private_display_values_are_resolved_locally_and_a_cancelled_proposal_stays_cancelled(): void
    {
        $member = User::factory()->create(['display_preferences' => ['textSize' => 150, 'contrast' => true]]);
        $this->viewer($member);
        $provider = $this->script(ScriptedProvider::call('prepare_appearance', '{"appearance":"larger"}'), 'Review the size before continuing.');
        $reply = $this->completed('Make the text larger.');
        $proposal = $reply['message']['proposal'];
        $this->assertSame('text175', $proposal['appearance']);
        $this->assertSame('{"requires_confirmation":true}', $provider->requests[1]['input'][2]['output']);
        $path = '/assistant/confirm/'.$proposal['id'];
        $this->deleteJson($path)->assertNoContent();
        $this->postJson($path, [])->assertConflict();
        $this->assertSame(0, $member->refresh()->display_revision);
    }
}
