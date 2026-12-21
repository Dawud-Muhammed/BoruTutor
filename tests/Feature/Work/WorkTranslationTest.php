<?php

declare(strict_types=1);

namespace Tests\Feature\Work;

use App\Actions\Requests\CloseTutoringRequest;
use App\Actions\Requests\SaveTutoringRequest;
use App\Jobs\TranslateContent;
use App\Models\MemberProfile;
use App\Models\TranslationSource;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Assistant\AssistantCase;
use Tests\Support\OfferFixtures;

final class WorkTranslationTest extends AssistantCase
{
    use OfferFixtures;

    private const REQUEST = ['field' => 'brief', 'locale' => 'am', 'version' => 1];

    private function start(): void
    {
        $this->viewer(User::factory()->create(['locale' => 'am']));
        Queue::fake();
    }

    public function test_only_the_public_brief_is_sent_on_demand_and_cached_until_revision(): void
    {
        $author = $this->participant('Private learner');
        $request = $this->openRequest($author, ['private_support' => 'Private reading notes']);
        $this->start();
        $expected = 'እባክዎ በካሬ እኩልታዎች ላይ ይርዱኝ።';
        $provider = $this->script(['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text',
            'text' => json_encode(['source' => 'en', 'target' => 'am', 'translation' => $expected], JSON_THROW_ON_ERROR)]]]);
        $detail = '/find-work/'.$request->public_id;
        $url = $detail.'/translation';
        $poll = $url.'?'.http_build_query(self::REQUEST);
        $this->get($detail)->assertOk();
        $this->getJson($poll)->assertNotFound();
        Queue::assertNotPushed(TranslateContent::class);
        foreach ([['field' => 'private_support'], ['field' => 'objective'], ['field' => 'bio'], ['text' => 'Arbitrary text']] as $bad) {
            $this->postJson($url, $bad + self::REQUEST)->assertUnprocessable();
        }
        $this->postJson($url, ['version' => 2] + self::REQUEST)->assertConflict();
        for ($i = 0; $i < 2; $i++) {
            $this->postJson($url, self::REQUEST)->assertOk()->assertJsonPath('status', 'pending');
        }
        Queue::assertPushed(TranslateContent::class, 1);
        $source = TranslationSource::where('kind', 'work')->sole();
        $this->getJson('/translations/'.$source->id.'?locale=am')->assertNotFound();
        app()->call([Queue::pushed(TranslateContent::class)->last(), 'handle']);
        self::assertCount(1, $provider->requests);
        self::assertSame(['source' => null, 'target' => 'am', 'text' => 'Please help with quadratic equations.'],
            json_decode($provider->requests[0]['input'], true, flags: JSON_THROW_ON_ERROR));
        self::assertArrayNotHasKey('tools', $provider->requests[0]);
        $this->getJson($poll)->assertOk()->assertJsonPath('status', 'ready')->assertJsonPath('text', $expected)->assertJsonMissingPath('original');
        $this->postJson($url, self::REQUEST)->assertJsonPath('text', $expected);
        Queue::assertPushed(TranslateContent::class, 1);
        self::assertSame('Please help with quadratic equations.', $this->get($detail)->inertiaProps('item.brief'));
        app(SaveTutoringRequest::class)->execute($author, $this->requestData(['brief' => 'Help explain exponents.']), $request->public_id, $request->version);
        $this->assertDatabaseMissing('translation_sources', ['id' => $source->id]);
        $this->assertDatabaseMissing('content_translations', ['source_id' => $source->id]);
        $this->getJson($poll)->assertConflict();
    }

    public function test_drafts_direct_requests_and_revoked_publication_cannot_send_passages(): void
    {
        $author = $this->participant();
        $tutor = $this->participant('Tutor', 'tutor');
        $draft = $this->draftRequest($author);
        $direct = $this->opportunity($author, ['target' => MemberProfile::findOrFail($tutor->id)->public_id]);
        $closed = $this->openRequest($author);
        app(CloseTutoringRequest::class)->execute($author, $closed->public_id, $closed->version, 'closed');
        $active = $this->openRequest($author);
        $this->start();
        $provider = $this->script();
        foreach ([$draft, $direct, $closed] as $item) {
            $this->postJson('/find-work/'.$item->public_id.'/translation', self::REQUEST)->assertNotFound();
        }
        Queue::assertNotPushed(TranslateContent::class);
        $url = '/find-work/'.$active->public_id.'/translation';
        $this->postJson($url, self::REQUEST)->assertOk()->assertJsonPath('status', 'pending');
        DB::table('users')->where('id', $author->id)->update(['suspended_at' => now()]);
        app()->call([Queue::pushed(TranslateContent::class)->last(), 'handle']);
        self::assertSame([], $provider->requests);
        $this->postJson($url, self::REQUEST)->assertNotFound();
        $this->assertDatabaseCount('content_translations', 0);
        config(['ai.translation' => false]);
        $this->postJson($url, self::REQUEST)->assertForbidden();
    }
}
