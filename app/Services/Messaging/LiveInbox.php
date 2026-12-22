<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Models\User;
use App\Policies\ConversationPolicy;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;

final class LiveInbox
{
    public static function enabled(): bool
    {
        $connection = config('broadcasting.connections.reverb');

        return config('broadcasting.default') === 'reverb' && config('session.driver') === 'database'
            && filled($connection['key']) && filled($connection['secret']) && filled($connection['app_id'])
            && filled($connection['options']['host'])
            && ($connection['options']['useTLS'] || (app()->environment('local', 'testing') && in_array($connection['options']['host'], ['127.0.0.1', 'localhost'], true)));
    }

    /** @return array<string,mixed>|null */
    public static function browser(User $actor, string $session): ?array
    {
        if (! self::enabled()) {
            return null;
        }
        $server = config('broadcasting.connections.reverb');

        return ['key' => $server['key'], 'host' => $server['options']['host'], 'port' => $server['options']['port'],
            'secure' => $server['options']['useTLS'], 'channel' => 'inbox.'.self::token($actor, $session)];
    }

    public static function token(User $actor, string $session): string
    {
        return hash_hmac('sha256', "inbox|{$actor->id}|{$actor->session_version}|{$session}", config('app.key'));
    }

    public static function sessions(int $recipient): Builder
    {
        return DB::table(config('session.table'))->where('user_id', $recipient)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->timestamp);
    }

    public static function signal(User $recipient, ?int $conversationId): void
    {
        if (! self::enabled()) {
            return;
        }
        $thread = null;
        if ($conversationId !== null) {
            $thread = app(ConversationPolicy::class)->visible($recipient)->where('t.id', $conversationId)->value('t.public_id');
            if (! $thread) {
                return;
            }
        }
        // Only live database sessions receive a hint. Neither channel contains a session identifier.
        $sessions = self::sessions($recipient->id)->pluck('id');
        $channels = [];
        foreach ($sessions as $session) {
            $token = self::token($recipient, $session);
            $channels[] = new PrivateChannel('inbox.'.$token);
            if ($thread) {
                $channels[] = new PrivateChannel('thread.'.$thread.'.'.$token);
            }
        }
        foreach (array_chunk($channels, 50) as $batch) {
            Broadcast::connection('reverb')->broadcast($batch, 'changed', []);
        }
    }
}
