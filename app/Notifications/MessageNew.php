<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Policies\ConversationPolicy;
use App\Services\Messaging\ConversationLocks;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class MessageNew extends Notification
{
    private bool $seen = false;

    public function __construct(private readonly int $recipient, public readonly int $conversationId, private readonly int $messageId)
    {
        $this->id = Uuid::uuid5(Uuid::NAMESPACE_URL, "urn:borututor:message:$messageId:$recipient")->toString();
    }

    /** Re-resolve the recipient and the source under the same locks as sending. */
    public function current(User $actor): bool
    {
        if ($actor->id !== $this->recipient) {
            return false;
        }
        $query = app(ConversationPolicy::class)->visible($actor)->where('t.id', $this->conversationId);
        $source = (clone $query)->first();
        if (! $source) {
            return false;
        }
        ConversationLocks::hold($source);
        DB::table('conversations')->where('id', $this->conversationId)->lockForUpdate()->firstOrFail();
        $current = $query->first();
        if (! $current || ! DB::table('messages')->where('conversation_id', $this->conversationId)
            ->where('sender_id', '<>', $actor->id)->where('id', $this->messageId)->exists()) {
            return false;
        }
        $this->seen = $current->read_message_id >= $this->messageId;

        return true;
    }

    public function initialDatabaseReadAtValue(): ?string
    {
        return $this->seen ? now()->toISOString() : null;
    }

    /** @return list<string> */
    public function via(): array
    {
        return ['database'];
    }

    public function databaseType(): string
    {
        return 'message.new';
    }

    /** @return list<int> Internal foreign keys only. */
    public function toDatabase(): array
    {
        return [$this->conversationId, $this->messageId];
    }
}
