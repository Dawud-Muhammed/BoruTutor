<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging;

use App\Actions\Bookings\CancelBooking;
use App\Actions\Messaging\MarkConversationRead;
use App\Actions\Messaging\SendMessage;
use App\Actions\Messaging\UploadAttachment;
use App\Actions\Notifications\UpdateNotificationPreferences;
use App\Jobs\DeliverNotification;
use App\Models\User;
use App\Notifications\MessageNew;
use App\Policies\ConversationPolicy;
use App\Queries\Messaging\Attachments;
use App\Queries\NotificationInbox;
use Database\Factories\LearningAttachmentFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Bookings\BookingRaces;
use Tests\TestCase;

final class ConversationConcurrencyTest extends TestCase
{
    use BookingRaces, ConversationScenarios;

    private function direct(): string
    {
        return $this->openFor($this->customer, 'invitation', $this->invitation($this->opportunity($this->customer)));
    }

    private function delivery(User $recipient, string $thread, string $message): DeliverNotification
    {
        $record = app(ConversationPolicy::class)->lookup($recipient, $thread);

        return new DeliverNotification($recipient->id, new MessageNew($recipient->id, $record->id, (int) $message));
    }

    #[DataProvider('orders')]
    public function test_two_parties_start_one_conversation(bool $tutorFirst): void
    {
        $id = $this->invitation($this->opportunity($this->customer));
        $customer = fn () => $this->openFor($this->customer, 'invitation', $id);
        $tutor = fn () => $this->openFor($this->tutor, 'invitation', $id);
        $this->race($tutorFirst ? $tutor : $customer, $tutorFirst ? $customer : $tutor);
        self::assertSame($tutor(), $customer());
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_participants', 2);
    }

    public function test_duplicate_send_lost_response_and_an_unrelated_conversation_in_the_same_session(): void
    {
        $thread = $this->direct();
        $request = $this->opportunity($this->participant());
        $other = $this->openFor($this->tutor, 'proposal', (string) $this->apply($this->tutor, $request));
        $otherId = app(ConversationPolicy::class)->lookup($this->tutor, $other)->id;
        $operation = (string) Str::uuid();
        $send = fn () => app(SendMessage::class)->execute($this->tutor, $thread, $operation, 'Please bring the examples.');
        $jobs = DB::table('jobs')->count();
        $this->race($send, function () use ($other, $send) {
            $this->postText($this->tutor, $other);
            $send();
        }, whileBlocked: fn () => $this->assertDatabaseHas('messages', ['conversation_id' => $otherId]));

        // The first response was lost. The original operation must recover its receipt.
        $record = DB::table('messages')->where('operation_id', $operation)->sole();
        self::assertSame((string) $record->id, $send());
        $this->assertDatabaseCount('messages', 2);
        self::assertSame(2, DB::table('access_events')->where('action', 'message.sent')->count());
        $this->assertDatabaseCount('jobs', $jobs + 2);
    }

    public function test_rollback_discards_the_message_and_outbox_together_and_allows_retry(): void
    {
        $thread = $this->direct();
        $operation = (string) Str::uuid();
        $send = fn () => app(SendMessage::class)->execute($this->customer, $thread, $operation, 'Try the third example.');
        $jobs = DB::table('jobs')->count();
        try {
            DB::transaction(function () use ($send) {
                $send();
                throw new RuntimeException('Discard pending commit');
            });
        } catch (RuntimeException $error) {
            self::assertSame('Discard pending commit', $error->getMessage());
        }
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('jobs', $jobs);
        $this->assertDatabaseMissing('access_events', ['action' => 'message.sent']);
        $this->race($send, $send);
        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseCount('jobs', $jobs + 1);
    }

    #[DataProvider('orders')]
    public function test_a_member_cannot_send_or_bind_a_file_after_removal(bool $removedFirst): void
    {
        [$group, $removed, $other, $thread] = $this->groupChat();
        $disk = Storage::disk('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('messages'));
        $file = app(UploadAttachment::class)->execute($removed, $thread, LearningAttachmentFactory::graph());
        $operation = (string) Str::uuid();
        $send = fn () => app(SendMessage::class)->execute($removed, $thread, $operation, 'Here is the graph.', [$file['id']]);
        $revoke = fn () => $this->removeLearner($group, $removed);
        $this->race($removedFirst ? $revoke : $send, $removedFirst ? $send : $revoke, $removedFirst ? '404' : 'ok');

        $jobs = DB::table('jobs')->count();
        $this->blocked($send);
        $this->blocked(fn () => app(Attachments::class)->download($removed, $thread, $file['id']));
        $this->assertDatabaseCount('jobs', $jobs);
        $this->assertDatabaseCount('messages', $removedFirst ? 0 : 1);
        self::assertSame($removedFirst, DB::table('message_attachments')->sole()->message_id === null);
        self::assertSame($removedFirst ? 0 : 1, DB::table('access_events')->where('action', 'message.sent')->count());
        if (! $removedFirst) {
            self::assertNotEmpty(app(Attachments::class)->download($other, $thread, $file['id']));
        }
    }

    #[DataProvider('orders')]
    public function test_booking_restriction_and_message_serialize(bool $restrictedFirst): void
    {
        $booking = $this->confirmed();
        $thread = $this->openFor($this->customer, 'booking', $booking);
        $version = $this->booking($booking)->version;
        $cancel = fn () => app(CancelBooking::class)->execute($this->customer, $booking, $version, 'Request a review.');
        $send = fn () => $this->postText($this->tutor, $thread);
        $this->race($restrictedFirst ? $cancel : $send, $restrictedFirst ? $send : $cancel, $restrictedFirst ? '404' : 'ok');
        self::assertSame('review', $this->booking($booking)->status);
        $this->inaccessible($this->tutor, $thread);
        $this->assertDatabaseCount('messages', $restrictedFirst ? 0 : 1);
    }

    #[DataProvider('orders')]
    public function test_recipient_selection_agrees_with_the_current_memberships_at_commit(bool $removedFirst): void
    {
        [$group, $removed, $other, $thread] = $this->groupChat();
        $before = DB::table('jobs')->count();
        $send = fn () => $this->postText($other, $thread);
        $revoke = fn () => $this->removeLearner($group, $removed);
        $pending = 0;
        $this->race($removedFirst ? $revoke : $send, $removedFirst ? $send : $revoke,
            whileBlocked: static function () use (&$pending) {
                $pending = DB::table('jobs')->count();
            });
        // Count just the send, excluding the participation and agreement notices.
        self::assertSame($removedFirst ? 2 : 3, $removedFirst ? DB::table('jobs')->count() - $pending : $pending - $before);
        $policy = app(ConversationPolicy::class);
        self::assertEqualsCanonicalizing([$this->customer->id, $this->tutor->id, $other->id],
            $policy->recipients($policy->lookup($other, $thread, true)));
        $this->inaccessible($removed, $thread);
    }

    #[DataProvider('orders')]
    public function test_two_read_markers_always_retain_the_latest_seen_message(bool $olderFirst): void
    {
        $thread = $this->direct();
        $one = $this->postText($this->tutor, $thread);
        $two = $this->postText($this->tutor, $thread);
        $mark = app(MarkConversationRead::class);
        $older = fn () => $mark->execute($this->customer, $thread, $one);
        $newer = fn () => $mark->execute($this->customer, $thread, $two);
        $this->race($olderFirst ? $older : $newer, $olderFirst ? $newer : $older);
        self::assertSame($two, $older());
        self::assertSame((int) $two, app(ConversationPolicy::class)->lookup($this->customer, $thread)->read_message_id);
        self::assertNull(app(ConversationPolicy::class)->lookup($this->tutor, $thread)->read_message_id);
    }

    #[DataProvider('orders')]
    public function test_arrival_while_reading_remains_unread(bool $readFirst): void
    {
        $thread = $this->direct();
        $one = $this->postText($this->tutor, $thread);
        $read = fn () => app(MarkConversationRead::class)->execute($this->customer, $thread, $one);
        $send = fn () => $this->postText($this->tutor, $thread, 'A second question.');
        $this->race($readFirst ? $read : $send, $readFirst ? $send : $read);
        $position = app(ConversationPolicy::class)->lookup($this->customer, $thread)->read_message_id;
        self::assertSame((int) $one, $position);
        self::assertSame(1, DB::table('messages')->where('id', '>', $position)->count());
    }

    public function test_concurrent_workers_deliver_a_message_notice_exactly_once(): void
    {
        $thread = $this->direct();
        $job = $this->delivery($this->customer, $thread, $this->postText($this->tutor, $thread));
        $this->race($job->handle(...), $job->handle(...));
        $job->handle();
        self::assertSame(1, NotificationInbox::visible($this->customer)->where('type', 'message.new')->count());
    }

    #[DataProvider('orders')]
    public function test_a_worker_rechecks_access_and_earlier_notices_disappear_on_removal(bool $removedFirst): void
    {
        [$group, $removed, $other, $thread] = $this->groupChat();
        $job = $this->delivery($removed, $thread, $this->postText($other, $thread));
        $revoke = fn () => $this->removeLearner($group, $removed);
        $this->race($removedFirst ? $revoke : $job->handle(...), $removedFirst ? $job->handle(...) : $revoke);
        $job->handle();
        self::assertSame($removedFirst ? 0 : 1, DB::table('notifications')->where('type', 'message.new')->count());
        self::assertFalse(NotificationInbox::visible($removed)->where('type', 'message.new')->exists());
        $this->inaccessible($removed, $thread);
    }

    #[DataProvider('orders')]
    public function test_preference_writes_are_serialized_per_recipient(bool $enableFirst): void
    {
        $change = app(UpdateNotificationPreferences::class);
        $enable = fn () => $change->execute($this->customer, 'messages', true);
        $disable = fn () => $change->execute($this->customer, 'messages', false);
        $this->race($enableFirst ? $enable : $disable, $enableFirst ? $disable : $enable);
        $preferences = DB::table('notification_preferences')->where('user_id', $this->customer->id)->where('category', 'messages');
        self::assertSame(! $enableFirst, $preferences->sole()->enabled);
    }

    #[DataProvider('orders')]
    public function test_delivery_honors_a_preference_change_committed_first(bool $disableFirst): void
    {
        $thread = $this->direct();
        $job = $this->delivery($this->customer, $thread, $this->postText($this->tutor, $thread));
        $disable = fn () => app(UpdateNotificationPreferences::class)->execute($this->customer, 'messages', false);
        $this->race($disableFirst ? $disable : $job->handle(...), $disableFirst ? $job->handle(...) : $disable);
        self::assertSame($disableFirst ? 0 : 1, DB::table('notifications')->where('type', 'message.new')->count());
        $this->assertDatabaseCount('messages', 1);
    }
}
