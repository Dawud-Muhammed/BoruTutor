<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Policies\ConversationPolicy;
use App\Services\Messaging\LiveInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Str;

final class ChannelController
{
    public function __invoke(Request $request, ConversationPolicy $policy): JsonResponse
    {
        $actor = $request->user();
        abort_unless(LiveInbox::enabled() && $request->header('X-Inbox-Scope') === (string) $actor->id
            && $actor->can('manage', $actor), 403);
        $origin = $request->header('Origin');
        abort_if($origin !== null && $origin !== rtrim((string) config('app.url'), '/'), 403);
        $request->validate([
            'socket_id' => ['required', 'string', 'max:80', 'regex:/^\d+\.\d+$/D'],
            'channel_name' => ['required', 'string', 'max:165', 'regex:/^private-(inbox|thread\.[a-f0-9-]{36})\.[a-f0-9]{64}$/D'],
        ]);

        $matches = static fn (User $user, string $token): bool => hash_equals(LiveInbox::token($user, $request->session()->getId()), $token);
        Broadcast::channel('inbox.{token}', $matches);
        Broadcast::channel('thread.{thread}.{token}', static fn (User $user, string $thread, string $token): bool => $matches($user, $token) && Str::isUuid($thread) && $policy->visible($user)->where('t.public_id', $thread)->exists());

        return response()->json(Broadcast::auth($request));
    }
}
