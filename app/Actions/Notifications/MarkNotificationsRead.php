<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Jobs\SignalInbox;
use App\Models\User;
use App\Policies\ConversationPolicy;
use App\Queries\NotificationInbox;
use Illuminate\Support\Facades\DB;

final class MarkNotificationsRead
{
    public function handle(User $actor, ?string $id, ?string $through = null): ?string
    {
        return DB::transaction(static function () use ($actor, $id, $through): ?string {
            $current = $actor->lockForAccountChange();
            abort_if($current->isPrivileged() && ! $current->privilegedReady(), 403);
            $rows = NotificationInbox::visible($current);
            $destination = null;
            if ($id === null) {
                $changed = $rows->whereNull('read_at')->where('delivery_number', '<=', NotificationInbox::boundary($current, $through ?? ''))->update(['read_at' => now()]);
            } else {
                $notice = $rows->findOrFail($id);
                if ($notice->type === 'message.new') {
                    $publicId = app(ConversationPolicy::class)->visible($current)->where('t.id', $notice->data[0])->value('t.public_id');
                    abort_unless($publicId, 404);
                    $destination = route('messages.show', $publicId, false);
                }
                $changed = ! $notice->read();
                $notice->markAsRead();
            }
            if ($changed) {
                SignalInbox::schedule($current->id);
            }

            return $destination;
        }, 3);
    }
}
