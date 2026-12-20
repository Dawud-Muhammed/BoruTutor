<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class MarkNotificationsRead
{
    public function handle(User $actor, ?string $id): void
    {
        DB::transaction(static function () use ($actor, $id): void {
            $current = $actor->lockForAccountChange();
            abort_if($current->isPrivileged() && ! $current->privilegedReady(), 403);

            if ($id === null) {
                $current->unreadNotifications()->update(['read_at' => now()]);
            } else {
                $current->notifications()->findOrFail($id)->markAsRead();
            }
        });
    }
}
