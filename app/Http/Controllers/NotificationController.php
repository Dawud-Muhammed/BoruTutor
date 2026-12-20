<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Notifications\MarkNotificationsRead;
use App\Http\Requests\Notifications\InboxRequest;
use App\Queries\NotificationInbox;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

final class NotificationController
{
    public function index(InboxRequest $request, NotificationInbox $inbox): Response
    {
        return Inertia::render('notifications', ['inbox' => $inbox->history($request->user())]);
    }

    public function preview(InboxRequest $request, NotificationInbox $inbox): JsonResponse
    {
        return response()->json($inbox->preview($request->user()));
    }

    public function read(InboxRequest $request, MarkNotificationsRead $mark, ?string $notification = null): JsonResponse
    {
        $mark->handle($request->user(), $notification);

        return response()->json(['unreadCount' => NotificationInbox::unread($request->user())]);
    }
}
