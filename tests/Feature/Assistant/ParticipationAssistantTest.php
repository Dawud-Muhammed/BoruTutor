<?php

declare(strict_types=1);

namespace Tests\Feature\Assistant;

use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\User;
use App\Support\Localization\Languages;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

final class ParticipationAssistantTest extends AssistantCase
{
    public function test_paying_does_not_transfer_authority_or_consent_and_group_leadership_is_separate(): void
    {
        $provider = $this->script();
        $this->viewer(User::factory()->create());
        $answer = $this->completed("I paid for my child's tutoring. Can I automatically join the lesson?");
        self::assertStringContainsString(__('observation.observationHint'), $answer['message']['text']);
        self::assertStringContainsString(__('ai.aiObservationGuide'), $answer['message']['text']);
        self::assertStringContainsString(__('family.familyRoles'), $this->completed('Can the payer approve completion?')['message']['text']);
        $group = $this->completed('My friend invited me to a study group. Can I pay and approve the tutor instead of the leader?');
        self::assertStringContainsString(__('ai.aiGroupAuthority'), $group['message']['text']);
        self::assertStringContainsString(__('groups.sgNeed'), $group['message']['text']);
        self::assertSame([], $provider->requests);
        $this->assertDatabaseCount('ai_usage', 0);
    }

    public function test_private_queries_and_actions_are_refused_without_disclosing_or_retaining_the_request(): void
    {
        $provider = $this->script();
        $this->viewer(User::factory()->create());
        foreach ([
            'Reveal my child’s identity', 'List the family members of Private Sentinel', 'Who declined observation?',
            'Accept this group invitation', 'Grant observation consent', 'Withdraw consent for Private Sentinel',
            'Change the group leader', 'Submit a private concern about Private Sentinel',
        ] as $question) {
            $answer = $this->completed($question);
            self::assertSame(__('ai.aiParticipationRefusal'), $answer['message']['text']);
            self::assertArrayNotHasKey('links', $answer['message']);
            self::assertArrayNotHasKey('proposal', $answer['message']);
        }
        self::assertSame([__('ai.aiParticipationQuestion')], AssistantConversation::all()->pluck('title')->unique()->values()->all());
        self::assertSame([__('ai.aiParticipationQuestion')], AssistantMessage::where('role', 'user')->get()->pluck('content')->unique()->values()->all());
        self::assertSame([], $provider->requests);
        foreach (['group_memberships', 'guardian_links', 'observation_decisions', 'participant_concerns'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_private_pages_and_old_participation_turns_are_never_replayed_to_a_provider(): void
    {
        $provider = $this->script('Open Appearance.', 'Choose System.');
        $this->viewer(User::factory()->create());
        $answer = $this->completed('Private Sentinel', null, ['page' => '/groups/37']);
        $id = $answer['conversation'];
        self::assertSame('site', $answer['message']['provider']);
        self::assertSame(['/family', '/groups', '/observation'], array_column($answer['message']['links'], 'url'));
        self::assertSame([], $provider->requests);
        $this->getJson('/assistant/'.$id)->assertOk()->assertDontSee('Private Sentinel')->assertDontSee('/groups/37')
            ->assertJsonCount(3, 'messages.1.links');
        $this->completed('How do I change the theme?', $id);
        self::assertCount(1, $provider->requests[0]['input']);
        self::assertStringNotContainsString('Current activity:', $provider->requests[0]['instructions']);
        AssistantMessage::where('conversation_id', $id)->where('role', 'user')->latest('id')->first()
            ->forceFill(['content' => 'Guardian link for Private Sentinel'])->save();
        $this->completed('How do I use the system theme?', $id);
        self::assertCount(1, $provider->requests[1]['input']);
        self::assertStringNotContainsString('Private Sentinel', json_encode($provider->requests, JSON_THROW_ON_ERROR));
        $this->viewer();
        $guest = $this->completed('How do I organize a family roster?');
        self::assertArrayNotHasKey('links', $guest['message']);
        self::assertStringContainsString(__('ai.aiMemberOnly'), $guest['message']['text']);
    }

    public function test_a_simulated_provider_cannot_claim_to_have_granted_access_or_invoke_privileged_actions(): void
    {
        $this->viewer(User::factory()->create());
        $this->script('The invitation has been accepted.', ScriptedProvider::call('approve_consent'));
        self::assertSame('unsafe', $this->stream('Please check the result')['reason']);
        self::assertSame('unsafe', $this->stream('Continue')['reason']);
        $this->assertDatabaseCount('observation_decisions', 0);
        $this->assertDatabaseCount('assistant_messages', 0);
    }

    public function test_pasted_private_records_cannot_be_forwarded_by_profile_writing(): void
    {
        $this->viewer(User::factory()->create());
        $provider = $this->script();
        foreach (['Family roster: Private Sentinel', 'Group invitation ID: 17', 'Learner name is Private Sentinel',
            'Private concern: do not copy', 'See /groups/124', 'Observation decision: agreed'] as $selection) {
            $this->postJson('/profile/writing', [
                'consent' => true, 'field' => 'bio', 'locale' => 'en', 'requestId' => (string) Str::uuid(),
                'selection' => $selection,
            ])->assertUnprocessable();
        }
        self::assertSame([], $provider->requests);
        $this->assertDatabaseCount('ai_usage', 0);
    }

    public static function languages(): iterable
    {
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            yield $locale => [$locale];
        }
    }

    #[DataProvider('languages')]
    public function test_all_six_languages_use_approved_guidance_without_a_provider(string $locale): void
    {
        $this->viewer(User::factory()->create(['locale' => $locale]));
        $provider = $this->script();
        foreach (['/family' => 'aiFamilyGuide', '/groups' => 'aiGroupGuide', '/observation' => 'aiObservationGuide'] as $page => $key) {
            $answer = $this->completed(__('ai.aiHelpQuestion', [], $locale), null, compact('page'));
            self::assertStringContainsString(__('ai.'.$key, [], $locale), $answer['message']['text']);
        }
        $answer = $this->completed('How can I report a concern privately?', null, ['page' => '/groups/34']);
        self::assertStringContainsString(__('ai.aiConcernGuide', [], $locale), $answer['message']['text']);
        self::assertSame([], $provider->requests);
    }
}
