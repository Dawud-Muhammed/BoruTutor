<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\User;
use App\Queries\Access\Pages;
use Illuminate\Notifications\DatabaseNotification;

final class NotificationInbox
{
    public static function unread(?User $user): int
    {
        if (! $user?->isEligible() || ($user->isPrivileged() && ! $user->privilegedReady())) {
            return 0;
        }

        return $user->unreadNotifications()->count();
    }

    /** @return array<string, mixed> */
    public function history(User $user): array
    {
        $items = $user->notifications()->latest()->orderByDesc('id')->paginate(15);

        return Pages::present($items, $this->present(...));
    }

    /** @return array<string, mixed> */
    public function preview(User $user): array
    {
        $items = $user->notifications()->latest()->orderByDesc('id')->limit(4)->get();

        return ['items' => $items->map($this->present(...))->all(), 'unreadCount' => self::unread($user)];
    }

    /** @return array{id:string, title:string, read:bool, time:string} */
    private function present(DatabaseNotification $notice): array
    {
        return [
            'id' => (string) $notice->getKey(),
            'title' => match ($notice->type) {
                'photo.removed' => 'inboxPhotoRemoved',
                'photo.updated' => 'inboxPhotoUpdated',
                default => 'inbox'.str_replace('.', '', ucwords($notice->type, '.')),
            },
            'read' => $notice->read(),
            'time' => $notice->created_at->toISOString(),
        ];
    }
}
