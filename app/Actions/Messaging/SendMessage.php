<?php

declare(strict_types=1);

namespace App\Actions\Messaging;

use App\Data\MessageContent;
use App\Jobs\DeliverNotification;
use App\Models\User;
use App\Notifications\MessageNew;
use App\Policies\ConversationPolicy;
use App\Queries\Messaging\Attachments;
use App\Services\Access\AccessAudit;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use LogicException;

final readonly class SendMessage
{
    public function __construct(private ConversationPolicy $policy, private AccessAudit $audit) {}

    /** @param list<string> $attachments */
    public function execute(User $actor, string $publicId, string $operationId, string $body, array $attachments = []): string
    {
        if (config('queue.connections.database.driver') !== 'database'
            || (config('queue.connections.database.connection') ?? config('database.default')) !== config('database.default')) {
            throw new LogicException('Messages and notification jobs must commit together.');
        }

        return DB::transaction(function () use ($actor, $publicId, $operationId, $body, $attachments) {
            $thread = $this->policy->lock($actor, $publicId);
            $body = MessageContent::validate($operationId, $body, $attachments);
            // Serialise the same sender's command even if the second tab changes context.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['send.'.$actor->id.'.'.strtolower($operationId)]);
            $key = ['sender_id' => $actor->id, 'operation_id' => $operationId];
            $previous = DB::table('messages')->where($key)->first();
            if ($previous) {
                abort_unless($previous->conversation_id === $thread->id && Crypt::decryptString($previous->body) === $body, 409);
                $files = Attachments::files($thread->id, [$previous->id]);
                $ids = array_column($files[$previous->id] ?? [], 'id');
                sort($ids);
                sort($attachments);
                abort_unless($ids === $attachments, 409);

                return (string) $previous->id;
            }

            $id = DB::table('messages')->insertGetId($key + ['conversation_id' => $thread->id, 'body' => Crypt::encryptString($body)]);
            Attachments::bind($actor, $thread, $id, $attachments);
            DB::table('conversations')->where('id', $thread->id)->update(['updated_at' => DB::raw('clock_timestamp()')]);
            $this->audit->record($actor, 'message.sent', 'conversation', $thread->id, after: ['record_id' => $id]);
            foreach ($this->policy->recipients($thread) as $recipient) {
                if ($actor->id !== $recipient) {
                    DeliverNotification::dispatch($recipient, new MessageNew($recipient, $thread->id, $id))
                        ->onConnection('database')->beforeCommit();
                }
            }

            return (string) $id;
        }, 3);
    }
}
