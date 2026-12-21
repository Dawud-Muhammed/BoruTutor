<?php

declare(strict_types=1);

namespace Tests\Feature\Work;

use App\Actions\Requests\CloseTutoringRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OfferFixtures;
use Tests\TestCase;

final class WorkBookmarkTest extends TestCase
{
    use OfferFixtures,RefreshDatabase;

    public function test_guest_return_is_local_and_never_auto_saves(): void
    {
        $item = $this->openRequest($this->participant());
        $detail = '/find-work/'.$item->public_id;
        $this->get($detail.'/sign-in?next=https://example.test')->assertRedirect('/login')->assertSessionHas('url.intended', $detail);
        $this->get('/login')->assertSessionHas('url.intended', $detail);
        foreach ([$detail.'?unsafe=string', '/saved-work', '//example.test'] as $url) {
            $this->withSession(['url.intended' => $url])->get('/login')->assertSessionMissing('url.intended');
        }
        $this->getJson('/saved-work')->assertUnauthorized();
        $this->putJson('/saved-work/'.$item->public_id)->assertUnauthorized();
        $this->assertDatabaseCount('request_bookmarks', 0);
    }

    public function test_saves_are_private_idempotent_and_removable_after_closure(): void
    {
        $author = $this->participant();
        $member = $this->participant();
        $item = $this->openRequest($author);
        $url = '/saved-work/'.$item->public_id;
        $this->asParticipant($member);
        $this->putJson($url)->assertForbidden();
        $this->withHeader('X-Profile-Scope', (string) $member->id);
        $this->putJson('/saved-work/'.$this->draftRequest($author)->public_id)->assertNotFound();
        $this->putJson($url)->assertExactJson(['saved' => true]);
        $this->putJson($url)->assertExactJson(['saved' => true]);
        $this->assertDatabaseCount('request_bookmarks', 1);
        self::assertTrue($this->get('/saved-work')->assertOk()->inertiaProps('items.0.saved'));
        self::assertTrue($this->get('/find-work')->inertiaProps('results.items.0.saved'));
        $this->asParticipant($author);
        $this->deleteJson($url)->assertForbidden();
        self::assertFalse($this->get('/find-work')->inertiaProps('results.items.0.saved'));
        self::assertSame([], $this->get('/saved-work?user_id='.$member->id)->inertiaProps('items'));
        $this->withHeader('X-Profile-Scope', (string) $author->id)->deleteJson($url)->assertOk();
        $this->assertDatabaseCount('request_bookmarks', 1);
        app(CloseTutoringRequest::class)->execute($author, $item->public_id, $item->version, 'closed');
        $this->asParticipant($member)->withHeader('X-Profile-Scope', (string) $member->id);
        $this->putJson($url)->assertNotFound();
        $saved = $this->get('/saved-work')->assertOk();
        self::assertTrue($saved->headers->hasCacheControlDirective('no-store'));
        self::assertSame([['publicId' => $item->public_id]], $saved->inertiaProps('items'));
        $this->deleteJson($url)->assertExactJson(['saved' => false]);
        $this->assertDatabaseCount('request_bookmarks', 0);
    }
}
