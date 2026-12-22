<?php

declare(strict_types=1);

namespace App\Queries;

use App\Data\NoticeCategories;
use App\Models\User;
use App\Policies\ConversationPolicy;
use App\Queries\Access\Pages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

final class NotificationInbox
{
    /** @return Builder<DatabaseNotification> */
    public static function visible(User $user): Builder
    {
        $query = $user->notifications()->getQuery();
        // Most members have no messages. Avoid compiling the roster checks on every page for them.
        if (! DB::table('conversation_participants')->where('user_id', $user->id)->exists()) {
            return $query->whereNull('conversation_id');
        }
        $allowed = app(ConversationPolicy::class)->visible($user)->select('t.id');

        return $query->where(fn ($q) => $q->whereNull('conversation_id')->orWhereIn('conversation_id', $allowed));
    }

    public static function unread(?User $user): int
    {
        if (! $user?->isEligible() || ($user->isPrivileged() && ! $user->privilegedReady())) {
            return 0;
        }

        return self::visible($user)->whereNull('read_at')->count();
    }

    /** Capture the last committed delivery before fetching this view, even if a delayed event has an older date. */
    private static function through(User $user): string
    {
        $number = (string) ($user->notifications()->max('delivery_number') ?? 0);

        return $number.'.'.hash_hmac('sha256', "seen|{$user->id}|{$user->session_version}|$number", config('app.key'));
    }

    public static function boundary(User $user, string $token): int
    {
        [$number,$signature] = explode('.', $token, 2) + [1 => ''];
        abort_unless(ctype_digit($number) && hash_equals(hash_hmac('sha256', "seen|{$user->id}|{$user->session_version}|$number", config('app.key')), $signature), 422);

        return (int) $number;
    }

    /** @return array<string,mixed> */
    public function history(User $user, ?string $category = null, ?string $state = null): array
    {
        $through = self::through($user);
        $query = self::visible($user);
        if ($category === 'essential') {
            $query->whereNotIn('type', array_merge(...array_values(NoticeCategories::OPTIONAL)));
        } elseif ($category) {
            $query->whereIn('type', NoticeCategories::OPTIONAL[$category]);
        }
        if ($state) {
            $query->whereNull('read_at', 'and', $state === 'read');
        }
        $items = $query->latest()->orderByDesc('id')->paginate(15);

        return Pages::present($items, $this->present(...)) + ['through' => $through, 'unreadCount' => self::unread($user),
            'preferences' => NoticeCategories::preferences($user)];
    }

    /** @return array<string,mixed> */
    public function preview(User $user): array
    {
        $through = self::through($user);
        $items = self::visible($user)->latest()->orderByDesc('id')->limit(4)->get();

        return ['items' => $items->map($this->present(...))->all(), 'unreadCount' => self::unread($user)] +
            ($items->isEmpty() ? [] : compact('through'));
    }

    /** @return array{id:string,title:string,read:bool,time:string} */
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
