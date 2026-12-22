<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Notifications\MarkNotificationsRead;
use App\Actions\Notifications\UpdateNotificationPreferences;
use App\Data\NoticeCategories;
use App\Http\Requests\Notifications\InboxRequest;
use App\Queries\Messaging\ConversationInbox;
use App\Queries\NotificationInbox;
use App\Services\Messaging\LiveInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class NotificationController
{
    public function index(InboxRequest $request, NotificationInbox $inbox): Response
    {
        return Inertia::render('notifications', ['inbox' => $inbox->history($request->user(), $request->validated('category'), $request->validated('state'))]);
    }

    public function history(InboxRequest $request, NotificationInbox $inbox): JsonResponse
    {
        return response()->json($inbox->history($request->user(), $request->validated('category'), $request->validated('state')));
    }

    public function preview(InboxRequest $request, NotificationInbox $inbox): JsonResponse
    {
        return response()->json($inbox->preview($request->user()));
    }

    public function status(InboxRequest $request, ConversationInbox $inbox): JsonResponse
    {
        $user = $request->user();
        $participates = DB::table('conversation_participants')->where('user_id', $user->id)->exists();

        return response()->json(['unreadCount' => NotificationInbox::unread($user), 'unreadMessages' => $participates ? $inbox->unread($user) : 0,
            'live' => LiveInbox::browser($user, $request->session()->getId())]);
    }

    public function preferences(InboxRequest $request, UpdateNotificationPreferences $update): JsonResponse
    {
        $update->execute($request->user(), $request->validated('preference'), $request->validated('enabled'));

        return response()->json(['preferences' => NoticeCategories::preferences($request->user())]);
    }

    public function read(InboxRequest $request, MarkNotificationsRead $mark, ?string $notification = null): JsonResponse
    {
        $destination = $mark->handle($request->user(), $notification, $request->validated('through'));

        return response()->json(['unreadCount' => NotificationInbox::unread($request->user())] + ($destination ? compact('destination') : []));
    }
}
