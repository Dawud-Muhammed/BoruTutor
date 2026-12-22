<?php

declare(strict_types=1);

namespace App\Actions\Messaging;

use App\Jobs\SignalInbox;
use App\Models\User;
use App\Policies\ConversationPolicy;
use Illuminate\Support\Facades\DB;

final readonly class MarkConversationRead
{
    public function __construct(private ConversationPolicy $policy) {}

    public function execute(User $actor, string $publicId, string $message): string
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,18}$/D', $message) && (string) (int) $message === $message, 422);

        return DB::transaction(function () use ($actor, $publicId, $message) {
            $thread = $this->policy->lock($actor, $publicId, false);
            abort_unless(DB::table('messages')->where('conversation_id', $thread->id)->where('id', $message)->exists(), 422);
            $participant = DB::table('conversation_participants')->where('conversation_id', $thread->id)->where('user_id', $actor->id);
            $position = (int) $participant->lockForUpdate()->value('read_message_id');
            if ($position < (int) $message) {
                $participant->update(['read_message_id' => $message]);
                $actor->unreadNotifications()->where('conversation_id', $thread->id)->where('message_id', '<=', $message)->update(['read_at' => now()]);
                SignalInbox::schedule($actor->id);

                return $message;
            }

            return (string) $position;
        }, 3);
    }
}
