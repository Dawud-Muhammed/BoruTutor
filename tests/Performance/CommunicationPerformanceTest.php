<?php

declare(strict_types=1);

namespace Tests\Performance;

use App\Actions\Messaging\MarkConversationRead;
use App\Actions\Messaging\SendMessage;
use App\Actions\Messaging\UploadAttachment;
use App\Jobs\DeliverNotification;
use App\Models\User;
use App\Notifications\MessageNew;
use App\Policies\ConversationPolicy;
use App\Queries\Messaging\Attachments;
use App\Queries\Messaging\ConversationInbox;
use App\Queries\NotificationInbox;
use Database\Factories\LearningAttachmentFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Bookings\BookingScenarios;
use Tests\Feature\Messaging\ConversationScenarios;
use Tests\TestCase;

/** Opt in on disposable PostgreSQL. Only aggregates and index names leave the process. */
final class CommunicationPerformanceTest extends TestCase
{
    use BookingScenarios, ConversationScenarios, MeasuresDatabaseOperations, RefreshDatabase;

    public function test_communication_with_growing_inboxes_and_group_history(): void
    {
        $this->setupWeek();
        $disk = Storage::disk('private-media');
        $this->beforeApplicationDestroyed(fn () => $disk->deleteDirectory('messages'));
        $direct = $this->openFor($this->tutor, 'invitation', $this->invitation($this->opportunity($this->customer)));
        [, $student, , $group] = $this->groupChat();
        $policy = app(ConversationPolicy::class);
        $thread = $policy->lookup($this->tutor, $group);
        $file = app(UploadAttachment::class)->execute($student, $group, LearningAttachmentFactory::graph());
        $attachment = app(SendMessage::class)->execute($student, $group, (string) Str::uuid(), 'My graph.', [$file['id']]);
        $inbox = app(ConversationInbox::class);
        $notices = app(NotificationInbox::class);
        $this->asParticipant($this->tutor);
        $headers = ['X-Inbox-Scope' => (string) $this->tutor->id, 'X-Profile-Scope' => (string) $this->tutor->id];
        $status = fn () => $this->getJson('/notifications/status', $headers)->assertOk()->json();
        $counts = [];

        foreach ([4 => 400, 12 => 2400, 24 => 12000] as $threads => $size) {
            $this->populate($threads, $size);
            $history = DB::table('messages')->where('conversation_id', $thread->id)->orderByDesc('id')->limit(9)->pluck('id');
            $latest = (string) $history->first();
            $after = (string) $history->last();
            $unread = DB::table('messages')->where('sender_id', '<>', $this->tutor->id)->count();
            $noticeCount = DB::table('notifications')->where('notifiable_id', $this->tutor->id)->count();
            fwrite(STDOUT, sprintf("threads=%d messages=%d unread=%d notices=%d recipient_notices=%d file=%dB\n",
                $threads, $size, $unread, DB::table('notifications')->count(), $noticeCount, $file['size']));

            $operations = [
                'listing' => fn () => $inbox->listing($this->tutor),
                'history' => fn () => $inbox->history($this->tutor, $group),
                'unread' => fn () => $inbox->unread($this->tutor),
                'notices' => fn () => $notices->history($this->tutor),
                'send' => fn () => $this->postText($this->tutor, $direct),
                'recipients' => fn () => $policy->recipients($thread),
                'groupSend' => fn () => $this->postText($student, $group),
                'read' => fn () => app(MarkConversationRead::class)->execute($this->tutor, $group, $latest),
                'reconnect' => fn () => $inbox->history($this->tutor, $group, after: $after),
                'download' => fn () => strlen(app(Attachments::class)->download($this->tutor, $group, $file['id'])),
                'worker' => fn () => (new DeliverNotification($this->tutor->id,
                    new MessageNew($this->tutor->id, $thread->id, (int) $attachment)))->handle(),
                'status' => $status,
                // A visible thread with no newer messages refreshes counts, the list and the current cursor.
                'fallback' => fn () => [
                    $status(),
                    $this->postJson('/messages/listing', ['page' => 1], $headers)->assertOk()->json(),
                    $this->postJson('/messages/'.$group.'/history', ['after' => $latest], $headers)->assertOk()->json(),
                ],
            ];
            foreach ($operations as $name => $operation) {
                [$time, $queries, $bytes, $log, $result] = $this->measure($operation);
                $counts[$name] ??= $queries;
                self::assertSame($counts[$name], $queries, $name);
                match ($name) {
                    'listing' => self::assertCount(min($threads, 20), $result['items']),
                    'history' => self::assertCount(30, $result['items']),
                    'reconnect' => self::assertCount(8, $result['items']),
                    'notices' => self::assertCount(15, $result['data']),
                    'unread' => self::assertSame($unread, $result),
                    'recipients' => self::assertCount(4, $result),
                    'download' => self::assertSame($file['size'], $result),
                    'read' => self::assertSame($latest, $result),
                    'status' => self::assertSame([$noticeCount, $unread], [$result['unreadCount'], $result['unreadMessages']]),
                    'fallback' => self::assertSame([], $result[2]['items']),
                    default => null,
                };
                fwrite(STDOUT, sprintf("%s queries=%d median=%.2fms json=%dB\n", $name, $queries, $time, $bytes));
                if ($size === 12000) {
                    $this->plan($name, $log);
                }
            }
        }
    }

    /** Generate only the history and notices in bulk. Every thread has a real source and participants. */
    private function populate(int $threads, int $size): void
    {
        for ($i = DB::table('conversations')->count(); $i < $threads; $i++) {
            $request = $this->opportunity($this->participant("Learner $i"));
            $this->openFor($this->tutor, 'proposal', (string) $this->apply($this->tutor, $request));
        }
        $more = $size - DB::table('messages')->count();
        DB::statement(<<<'SQL'
            WITH cohort AS (
                SELECT conversation_id, array_agg(user_id ORDER BY user_id) AS students,
                    row_number() OVER (ORDER BY conversation_id) AS thread, count(*) OVER () AS width
                FROM conversation_participants WHERE user_id <> ? GROUP BY conversation_id
            ), posted AS (
                INSERT INTO messages(conversation_id,sender_id,operation_id,body)
                SELECT conversation_id,
                    CASE WHEN ((n-1)/width)%2 = 1 THEN ?::bigint
                        ELSE students[1 + ((n-1)/(2*width))%cardinality(students)] END,
                    gen_random_uuid(), ?
                FROM cohort JOIN generate_series(1,?::int) n ON thread=1+(n-1)%width
                ORDER BY n
                RETURNING id,conversation_id,sender_id,created_at
            )
            INSERT INTO notifications(id,type,notifiable_type,notifiable_id,data,created_at,updated_at)
            SELECT gen_random_uuid(),'message.new',?,p.user_id,jsonb_build_array(m.conversation_id,m.id),m.created_at,m.created_at
            FROM posted m JOIN conversation_participants p USING(conversation_id) WHERE m.sender_id<>p.user_id
            SQL, [$this->tutor->id, $this->tutor->id, Crypt::encryptString('Please check the worked example before the lesson.'), $more, User::class]);
        DB::statement('UPDATE conversations AS t SET updated_at=(SELECT max(created_at) FROM messages WHERE conversation_id=t.id)');
        $this->assertDatabaseCount('messages', $size);
        DB::statement('ANALYZE conversations, conversation_participants, messages, notifications, message_attachments');
    }

    private function plan(string $name, array $log): void
    {
        $pattern = match ($name) {
            'listing' => '/conversation_participants.*limit 20/is',
            'history', 'reconnect' => '/from "messages" as "m".*limit 31/i',
            'unread' => '/sum\("unread"\)/i',
            'notices' => '/from "notifications".*limit 15/is',
            'recipients' => '/"cp"."user_id"/i',
            'download' => '/join "message_attachments"/i',
            default => null,
        };
        if ($pattern) {
            $this->explain($log, $pattern);
        }
    }
}
