<?php

declare(strict_types=1);

namespace Tests\Feature\Assistant;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

final class ContextTest extends AssistantCase
{
    /** @return iterable<string,array{string,string,string}> */
    public static function accountQuestions(): iterable
    {
        yield 'purpose' => ['What is BoruTutor?', 'availability', 'learners, guardians and tutors in Ethiopia'];
        yield 'accessibility' => ['I am having difficulty reading the text.', 'display', 'text size from 100 to 200 percent'];
        yield 'security' => ['How can I make my account more secure?', 'security', 'authenticator and a passkey'];
        yield 'future courses' => ['Can I browse courses?', 'availability', 'courses and books'];
        yield 'two-factor setup' => ['I want to enable two-factor authentication.', 'two_factor', 'is optional'];
    }

    #[DataProvider('accountQuestions')]
    public function test_retrieved_guidance_is_grounded_in_current_capabilities(string $question, string $topic, string $expected): void
    {
        $this->viewer(User::factory()->create());
        $provider = $this->script(ScriptedProvider::call('help', json_encode(['topic' => $topic], JSON_THROW_ON_ERROR)), 'Here is the requested guide.');
        $answer = $this->completed($question);
        $this->assertArrayNotHasKey('proposal', $answer['message']);
        $request = $provider->requests[1];
        $this->assertStringContainsString('signed-in member', $request['instructions']);
        $this->assertStringContainsString('future work', $request['instructions']);
        $this->assertStringContainsString($expected, $request['input'][2]['output']);
        $this->assertSame('simulated', $answer['message']['provider']);
    }

    public function test_current_page_changes_and_pronouns_follow_only_this_conversation(): void
    {
        $this->viewer(User::factory()->create(['locale' => 'en']));
        $provider = $this->script(
            'Enable two-factor authentication from Security.', 'It is optional.',
            'On this page you can change your theme.', 'Choose System.',
        );
        $question = 'I want to enable two-factor authentication.';
        $id = $this->completed($question, null, ['page' => '/dashboard'])['conversation'];
        $this->getJson('/assistant/'.$id)->assertJsonCount(2, 'messages');
        $this->completed('Is it mandatory?', $id, ['page' => '/settings/security']);
        $this->completed('What can I do on this page?', $id, ['page' => '/settings/appearance']);
        $this->completed('How can I follow my device theme?');
        $this->assertStringContainsString('Security after recent confirmation', $provider->requests[1]['instructions']);
        $this->assertSame($question, $provider->requests[1]['input'][0]['content']);
        $this->assertStringContainsString('Change theme, language or reading preferences', $provider->requests[2]['instructions']);
        $this->assertSame('It is optional.', $provider->requests[2]['input'][3]['content']);
        $this->assertCount(1, $provider->requests[3]['input']);
    }

    public function test_ui_language_changes_and_explicit_overrides_use_correct_history_language(): void
    {
        $member = User::factory()->create(['locale' => 'en']);
        $this->viewer($member);
        $provider = $this->script(
            'Use Forgot password to recover access.',
            'በመግቢያ ገጹ ላይ የይለፍ ቃልዎን ረስተዋል የሚለውን ይምረጡ።',
            '[so] Dooro bogga gelitaanka.',
            'የመግቢያ ገጹን ይክፈቱ።',
        );
        $id = $this->completed('How can I recover a forgotten password?')['conversation'];
        $this->postJson('/language', ['locale' => 'am'], ['X-Language-Scope' => (string) $member->id])->assertOk();
        $this->locale = 'am';
        $this->completed('Forgot password የት ነው?', $id);
        $this->assertStringContainsString('in Amharic', $provider->requests[1]['instructions']);
        $this->assertSame('Use Forgot password to recover access.', $provider->requests[1]['input'][1]['content']);
        $override = $this->stream('Now answer in Somali.', $id);
        $this->assertSame('so', $override['message']['locale']);
        $this->assertSame('Dooro bogga gelitaanka.', $override['message']['text']);
        $this->completed('እንዴት ልጀምር?', $id);
        $this->assertSame('am', $member->refresh()->locale);
        $this->getJson('/assistant/'.$id)
            ->assertJsonPath('messages.1.locale', 'en')
            ->assertJsonPath('messages.3.locale', 'am')
            ->assertJsonPath('messages.5.locale', 'so')
            ->assertJsonPath('messages.7.locale', 'am');
    }

    public function test_only_complete_same_provider_turns_can_leave_the_application(): void
    {
        $this->viewer();
        $provider = $this->script('First reply.', 'Second reply.', 'Newest reply.');
        $id = $this->completed('An old thread.')['conversation'];
        DB::table('assistant_messages')->where('conversation_id', $id)->update(['provider' => null]);
        $this->completed('New question.', $id);
        $this->assertSame([['role' => 'user', 'content' => 'New question.']], $provider->requests[1]['input']);
        DB::table('assistant_messages')->where('provider', 'simulated')->update(['provider' => 'live']);
        $this->completed('Today.', $id);
        $this->assertSame([['role' => 'user', 'content' => 'Today.']], $provider->requests[2]['input']);
        $this->getJson('/assistant/'.$id)->assertJsonPath('messages.1.provider', 'unknown')
            ->assertJsonPath('messages.3.provider', 'live')->assertJsonPath('messages.5.provider', 'simulated');
    }

    public function test_history_does_not_send_half_a_turn_when_the_byte_budget_is_exhausted(): void
    {
        $this->viewer();
        $provider = $this->script('Short answer.', 'Please clarify.');
        $long = str_repeat('ለምሳሌ ', 235);
        $id = $this->completed($long.'1')['conversation'];
        $this->completed($long.'2', $id);
        $this->assertSame([['role' => 'user', 'content' => $long.'2']], $provider->requests[1]['input']);
    }

    public function test_loss_of_assistant_access_in_flight_discards_the_response(): void
    {
        $this->viewer();
        $this->script(static function (): string {
            config(['ai.assistant' => false]);

            return 'Discard this reply.';
        });
        $this->assertSame('expired', $this->stream('Explain the home page.')['reason']);
        $this->assertDatabaseCount('assistant_conversations', 0);
        $this->assertDatabaseCount('assistant_messages', 0);
    }

    public function test_stateless_tool_round_preserves_reasoning_phase_and_ids_without_publishing_drafts(): void
    {
        $this->viewer();
        $items = [
            ['type' => 'reasoning', 'id' => 'rs_fixture', 'encrypted_content' => 'opaque-fixture', 'summary' => []],
            ['type' => 'message', 'role' => 'assistant', 'id' => 'msg_fixture', 'phase' => 'commentary',
                'content' => [['type' => 'output_text', 'text' => 'Working draft.']]],
            ['id' => 'fc_fixture', 'status' => 'completed'] + ScriptedProvider::call('navigation'),
        ];
        $provider = $this->script($items, 'Choose Register.', 'What else can I explain?');
        $reply = $this->completed('Where can I register?');
        $round = $provider->requests[1];
        $this->assertFalse($round['store']);
        $this->assertFalse($round['parallel_tool_calls']);
        $this->assertSame($items, array_slice($round['input'], 1, 3));
        $this->assertSame('function_call_output', $round['input'][4]['type']);
        $this->assertSame('fixture_call', $round['input'][4]['call_id']);
        $this->assertSame('Choose Register.', $reply['message']['text']);
        $this->completed('Thanks.', $reply['conversation']);
        $next = json_encode($provider->requests[2]['input'], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('opaque-fixture', $next);
        $this->assertStringNotContainsString('Working draft.', $next);
        $this->getJson('/assistant/'.$reply['conversation'])->assertJsonPath('messages.1.text', 'Choose Register.');
    }

    public function test_repeated_call_id_and_missing_final_output_never_create_a_proposal(): void
    {
        $this->viewer(User::factory()->create());
        $proposal = ScriptedProvider::call('prepare_appearance', '{"appearance":"dark"}');
        $this->script($proposal, ScriptedProvider::call('navigation'), $proposal, null);
        $this->assertSame('invalid', $this->stream('Change to dark mode.')['reason']);
        $this->assertSame('unavailable', $this->stream('Use dark mode.')['reason']);
        $this->assertDatabaseCount('assistant_executions', 0);
        $this->assertDatabaseCount('assistant_messages', 0);
    }

    public function test_account_revocation_between_rounds_stops_provider_dispatch(): void
    {
        $member = User::factory()->create();
        $this->viewer($member);
        $provider = $this->script(static function () use ($member): array {
            User::whereKey($member->id)->increment('session_version');

            return ScriptedProvider::call('navigation');
        });
        $this->assertSame('expired', $this->stream('Where are my settings?')['reason']);
        $this->assertCount(1, $provider->requests);
        $this->assertDatabaseCount('assistant_messages', 0);
    }
}
