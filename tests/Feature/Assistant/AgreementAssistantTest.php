<?php

declare(strict_types=1);

namespace Tests\Feature\Assistant;

use App\Models\AssistantMessage;
use App\Services\Assistant\AgreementGuidance;
use App\Support\Localization\Languages;
use Tests\Feature\Agreements\Agreements;

final class AgreementAssistantTest extends AssistantCase
{
    use Agreements;

    public function test_explanations_are_live_local_role_checked_and_never_in_the_model_transcript(): void
    {
        $this->parties();
        $r = $this->hired();
        $this->submit($r);
        $this->sign($this->customer, $r);
        $page = '/agreements/'.$r->public_id;
        $this->viewer($this->customer);
        $provider = $this->script('Please clarify.');
        $turn = $this->completed('Why am I paying 800 ETB?', null, ['page' => $page]);
        $reply = $turn['message'];
        self::assertSame('site', $reply['provider']);
        self::assertSame($page, $reply['links'][0]['url']);
        foreach (['800.00 ETB', '300.00 ETB', '500.00 ETB', '40.00 ETB', '760.00 ETB', __('agreements.agCurrent').' 1', __('agreements.agBoundary')] as $expected) {
            self::assertStringContainsString($expected, $reply['text']);
        }
        foreach (['Accept this agreement', 'Change my price', 'Show another customer’s agreement', 'Yes'] as $question) {
            $answer = $this->completed($question, $turn['conversation'], ['page' => $page])['message'];
            self::assertSame(__('ai.agHelpBoundary'), $answer['text']);
            self::assertArrayNotHasKey('proposal', $answer);
            self::assertSame([], $answer['links']);
        }
        $this->assertDatabaseCount('agreement_acceptances', 1);
        $this->assertDatabaseCount('agreement_revisions', 1);
        self::assertSame([], $provider->requests);
        foreach (AssistantMessage::all() as $message) {
            self::assertSame(__('agreements.agTitle'), $message->content);
        }
        $this->completed('What next?', $turn['conversation']);
        self::assertCount(1, $provider->requests);
        self::assertCount(1, $provider->requests[0]['input']);
        self::assertStringNotContainsString('800.00', json_encode($provider->requests, JSON_THROW_ON_ERROR));
        $this->viewer($this->participant());
        $denied = $this->completed('Explain my agreement', null, ['page' => $page]);
        self::assertSame(__('ai.agHelpBoundary'), $denied['message']['text']);
        self::assertSame([], $denied['message']['links']);
    }

    public function test_two_revisions_and_later_rates_are_explained_from_snapshots_in_every_language(): void
    {
        $this->parties();
        $r = $this->hired();
        $this->submit($r);
        $terms = $this->submission(1);
        $terms['amount'] = '900.00';
        $terms['lessons'][1]['allocation'] = '600.00';
        $this->submit($r, $terms, $this->tutor);
        $this->sign($this->customer, $r, 2);
        $this->sign($this->tutor, $r, 2);
        $this->commission(1);
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $answer = app(AgreementGuidance::class)->answer($this->tutor, 'What changed between these two versions?', '/agreements/'.$r->public_id, $locale);
            foreach (['800.00 ETB', '900.00 ETB', '855.00 ETB', '45.00 ETB', __('agreements.agCurrent', [], $locale).' 2', __('agreements.agRenew', [], $locale)] as $word) {
                self::assertStringContainsString($word, $answer['text']);
            }
            self::assertStringContainsString(__('work.workMinutes', ['count' => 90], $locale), $answer['text']);
            self::assertStringContainsString(__('agreements.agAllocation', [], $locale), $answer['text']);
            self::assertStringNotContainsString(__('agreements.agSchedule', [], $locale), $answer['text']);
        }
    }
}
