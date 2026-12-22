<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging;

use App\Actions\Messaging\SendMessage;
use App\Jobs\DeliverNotification;
use App\Jobs\PrunePhoto;
use App\Models\Media;
use App\Models\User;
use App\Notifications\MessageNew;
use App\Notifications\ProfilePhotoChanged;
use App\Queries\NotificationInbox;
use App\Services\Media\PhotoStorage;
use Database\Factories\LearningAttachmentFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Feature\Bookings\BookingScenarios;
use Tests\TestCase;

final class MessageDeliveryTest extends TestCase
{
    use BookingScenarios,ConversationScenarios,RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private-media');
        $this->setupWeek();
        $this->scope($this->customer);
    }

    private function scope(User $actor): void
    {
        $this->actingAs($actor)->withHeaders(['X-Profile-Scope' => (string) $actor->id, 'X-Inbox-Scope' => (string) $actor->id]);
    }

    private function thread(): string
    {
        $id = $this->invitation($this->opportunity($this->customer));

        return $this->postJson('/messages/open', ['kind' => 'invitation', 'context' => $id])->assertOk()->json('publicId');
    }

    private function staged(string $thread): string
    {
        return $this->post("/messages/$thread/upload", ['file' => LearningAttachmentFactory::graph()])
            ->assertOk()->assertJsonPath('type', 'image/jpeg')->assertDontSee('Motion graph')->json('id');
    }

    private function delivery(User $user, string $message): DeliverNotification
    {
        $id = DB::table('messages')->where('id', $message)->sole()->conversation_id;

        return new DeliverNotification($user->id, new MessageNew($user->id, $id, (int) $message));
    }

    public function test_message_is_encrypted_in_storage_and_only_the_scoped_history_contains_text(): void
    {
        $thread = $this->thread();
        $body = "ጥያቄ 25\n<em>graph</em> https://example.invalid/";
        $op = ['operationId' => (string) Str::uuid(), 'body' => $body];
        $jobs = DB::table('jobs')->count();
        $id = $this->postJson("/messages/$thread/send", $op)->assertOk()->json('id');
        $this->postJson("/messages/$thread/send", $op)->assertExactJson(['id' => $id]);
        $this->postJson("/messages/$thread/send", ['body' => 'changed'] + $op)->assertConflict();
        $this->assertDatabaseCount('jobs', $jobs + 1);
        $this->assertDatabaseCount('messages', 1);
        self::assertSame($body, Crypt::decryptString(DB::table('messages')->sole()->body));
        self::assertStringNotContainsString('graph', DB::table('jobs')->latest('id')->value('payload'));
        self::assertStringNotContainsString('graph', json_encode(DB::table('access_events')->where('action', 'message.sent')->sole(), JSON_THROW_ON_ERROR));
        $this->scope($this->tutor);
        $this->postJson('/messages/listing')->assertOk()->assertDontSee('graph')->assertJsonPath('items.0.unread', 1);
        $this->getJson('/notifications/status')->assertOk()->assertJsonPath('unreadMessages', 1);
        $history = $this->postJson("/messages/$thread/history")->assertOk()->assertJsonPath('items.0.body', $body);
        self::assertTrue($history->headers->hasCacheControlDirective('no-store'));
        $this->postJson("/messages/$thread/read", ['message' => $id])->assertOk();
        $this->delivery($this->tutor, $id)->handle();
        self::assertTrue($this->tutor->notifications()->sole()->read());
        $this->getJson('/notifications/preview')->assertOk()->assertDontSee('graph')->assertJsonPath('unreadCount', 0);
    }

    public function test_invalid_commands_never_select_a_recipient_or_change_chat(): void
    {
        $thread = $this->thread();
        $op = ['operationId' => (string) Str::uuid(), 'body' => 'test'];
        foreach ([['body' => "\u{200B}\u{00a0}\t"], ['body' => str_repeat('👋', 4001)], ['body' => 'abc'."\u{202e}"], ['body' => []], ['recipient' => $this->customer->id], ['operationId' => 'not-an-id'], ['attachments' => array_fill(0, 4, (string) Str::uuid())], ['attachments' => [(string) Str::uuid()]]] as $invalid) {
            $this->postJson("/messages/$thread/send", $invalid + $op)->assertUnprocessable();
        }
        foreach ([['after' => []], ['before' => '9999999999999999999'], ['after' => '-5'], ['before' => '1', 'after' => '2']] as $invalid) {
            $this->postJson("/messages/$thread/history", $invalid)->assertUnprocessable();
        }
        $this->withHeader('X-Profile-Scope', (string) $this->tutor->id)->postJson("/messages/$thread/send", $op)->assertForbidden();
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_attachment_cannot_be_taken_rebound_or_used_as_a_bearer_link(): void
    {
        $thread = $this->thread();
        foreach (['lecture.png' => '<svg onload="alert()"/>', 'homework.jpg' => "MZ\x90\x00", 'notes.pdf' => '<html>'] as $name => $bytes) {
            $this->post("/messages/$thread/upload", ['file' => UploadedFile::fake()->createWithContent($name, $bytes)])->assertUnprocessable();
        }
        $file = $this->staged($thread);
        $url = "/messages/$thread/attachments/$file";
        $this->getJson($url)->assertNotFound();
        $data = ['operationId' => (string) Str::uuid(), 'attachments' => [$file]];
        $this->scope($this->tutor);
        $this->postJson("/messages/$thread/send", $data)->assertUnprocessable();
        $this->scope($this->customer);
        $other = $this->thread();
        $this->postJson("/messages/$other/send", $data)->assertUnprocessable();
        $id = $this->postJson("/messages/$thread/send", $data)->assertOk()->json('id');
        $this->postJson("/messages/$thread/send", $data)->assertExactJson(['id' => $id]);
        $this->postJson("/messages/$thread/send", ['operationId' => (string) Str::uuid()] + $data)->assertUnprocessable();
        $this->getJson("/messages/$other/attachments/$file")->assertNotFound();
        $this->scope($this->tutor);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Content-Disposition', 'attachment; filename="attachment.jpg"')->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertStringStartsWith("\xff\xd8", $response->getContent());
        $key = Media::where('public_id', $file)->sole()->storage_key;
        self::assertSame($response->getContent(), Crypt::decryptString(Storage::disk('private-media')->get($key)));
        $this->scope($this->additionalTutor());
        $this->getJson($url)->assertNotFound();
        $this->postJson("/messages/$thread/history")->assertNotFound();
        $this->postJson("/messages/$thread/send", $data)->assertNotFound();
        $this->scope($this->tutor);
        Storage::disk('private-media')->put($key, 'damaged');
        $this->getJson($url)->assertStatus(503);
    }

    public function test_pruning_removes_only_abandoned_unheld_attachments(): void
    {
        $thread = $this->thread();
        $used = $this->staged($thread);
        $expired = $this->staged($thread);
        $held = $this->staged($thread);
        $this->postJson("/messages/$thread/send", ['operationId' => (string) Str::uuid(), 'attachments' => [$used]])->assertOk();
        $storage = app(PhotoStorage::class);
        $abandoned = Media::where('public_id', $expired)->sole();
        Media::where('public_id', $held)->update(['retain_until' => now()->addDays(2)]);
        $this->travel(2)->hours();
        self::assertTrue((new PrunePhoto($expired))->handle($storage));
        Storage::disk('private-media')->assertMissing($abandoned->storage_key);
        $this->assertDatabaseMissing('message_attachments', ['media_id' => $abandoned->id]);
        foreach ([$used, $expired, $held] as $token) {
            self::assertFalse((new PrunePhoto($token))->handle($storage));
        }
        $this->assertDatabaseHas('media', ['public_id' => $held]);
        $this->get("/messages/$thread/attachments/$used")->assertOk();
        $this->assertDatabaseHas('security_events', ['event' => 'attachment.pruned']);
    }

    public function test_fanout_failure_rolls_back_message_audit_bindings_and_all_jobs(): void
    {
        [,$sender,,$thread] = $this->groupChat();
        $this->scope($sender);
        $file = $this->staged($thread);
        $jobs = DB::table('jobs')->count();
        $attempts = 0;
        Event::listen(JobQueueing::class, static function () use (&$attempts): void {
            if (++$attempts === 2) {
                throw new RuntimeException('broken queue');
            }
        });
        try {
            app(SendMessage::class)->execute($sender, $thread, (string) Str::uuid(), 'Quiz', [$file]);
            self::fail('Expected queue failure');
        } catch (RuntimeException $error) {
            self::assertSame('broken queue', $error->getMessage());
        }
        $this->assertDatabaseCount('jobs', $jobs);
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseMissing('access_events', ['action' => 'message.sent']);
        $this->assertDatabaseMissing('notifications', ['type' => 'message.new']);
        $this->assertDatabaseHas('message_attachments', ['message_id' => null]);
        $this->assertDatabaseHas('media', ['public_id' => $file, 'status' => 'staged']);
    }

    public function test_stale_form_after_removal_cannot_send_bind_or_enqueue(): void
    {
        [$group,$one,,$thread] = $this->groupChat();
        $this->scope($one);
        $file = $this->staged($thread);
        $this->removeLearner($group, $one);
        $jobs = DB::table('jobs')->count();
        $this->blocked(fn () => app(SendMessage::class)->execute($one, $thread, (string) Str::uuid(), 'Stale', [$file]));
        $this->assertDatabaseCount('jobs', $jobs);
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseMissing('notifications', ['type' => 'message.new']);
        $this->assertDatabaseHas('message_attachments', ['message_id' => null]);
    }

    public function test_older_notice_view_cannot_swallow_a_late_delivery_even_at_identical_timestamps(): void
    {
        $thread = $this->thread();
        $one = $this->postText($this->customer, $thread);
        $two = $this->postText($this->customer, $thread);
        $this->scope($this->tutor);
        $this->delivery($this->tutor, $two)->handle();
        $snapshot = $this->getJson('/notifications/history?category=messages&state=unread')->assertOk()->json('through');
        $this->delivery($this->tutor, $one)->handle();
        $this->delivery($this->tutor, $one)->handle();
        $this->patchJson('/notifications/read', ['through' => '9.'.$snapshot])->assertUnprocessable();
        $this->patchJson('/notifications/read', ['through' => $snapshot])->assertOk()->assertJsonPath('unreadCount', 1);
        $this->assertDatabaseCount('notifications', 2);
        $notice = $this->tutor->unreadNotifications()->sole();
        self::assertSame((int) $one, $notice->message_id);
        $this->patchJson("/notifications/$notice->id/read")->assertOk()->assertJsonPath('destination', "/messages/$thread");
        $this->getJson('/notifications/status')->assertOk()->assertJsonPath('unreadCount', 0)->assertJsonPath('unreadMessages', 2);
    }

    public function test_pending_job_uses_current_preference_and_cannot_mute_security(): void
    {
        $thread = $this->thread();
        $job = $this->delivery($this->tutor, $this->postText($this->customer, $thread));
        $this->scope($this->tutor);
        $this->patchJson('/notifications/preferences', ['preference' => 'messages', 'enabled' => false])->assertOk()->assertJsonPath('preferences.messages', false);
        $job->handle();
        $this->assertDatabaseMissing('notifications', ['type' => 'message.new']);
        $this->patchJson('/notifications/preferences', ['preference' => 'essential', 'enabled' => false])->assertUnprocessable();
        (new DeliverNotification($this->tutor->id, new ProfilePhotoChanged($this->tutor->id, 1, true)))->handle();
        self::assertSame(1, NotificationInbox::unread($this->tutor));
        $this->getJson('/notifications/status')->assertOk()->assertJsonPath('unreadMessages', 1);
    }

    public function test_no_future_money_success_claim_is_accepted_by_the_current_inbox(): void
    {
        foreach (['funding.verified', 'delivery.approved', 'settlement.paid', 'dispute.resolved', 'refund.completed'] as $type) {
            try {
                DB::transaction(fn () => DB::table('notifications')->insert(['type' => $type, 'id' => (string) Str::uuid(),
                    'notifiable_type' => User::class, 'notifiable_id' => $this->customer->id, 'data' => '[]', 'created_at' => now(), 'updated_at' => now()]));
                self::fail('Unsupported financial claim');
            } catch (QueryException $error) {
                self::assertSame('23514', $error->getCode());
                self::assertStringContainsString('notifications_supported', $error->getMessage());
            }
        }
    }
}
