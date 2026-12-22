<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Messaging\MarkConversationRead;
use App\Actions\Messaging\OpenConversation;
use App\Actions\Messaging\SendMessage;
use App\Actions\Messaging\UploadAttachment;
use App\Http\Requests\MessageRequest;
use App\Policies\ConversationPolicy;
use App\Policies\ProposalPolicy;
use App\Queries\Messaging\Attachments;
use App\Queries\Messaging\ConversationContexts;
use App\Queries\Messaging\ConversationInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as Page;

final class MessageController
{
    public function index(Request $request, ProposalPolicy $members, ConversationPolicy $policy, ?string $publicId = null): Page
    {
        $members->member($request->user());
        if ($publicId !== null) {
            $policy->lookup($request->user(), $publicId);
        }

        return Inertia::render('messages/index', compact('publicId'));
    }

    public function listing(MessageRequest $request, ConversationInbox $inbox): JsonResponse
    {
        return response()->json($inbox->listing($request->user(), $request->validated('page', 1)));
    }

    public function contexts(MessageRequest $request, ConversationContexts $contexts): JsonResponse
    {
        return response()->json($contexts->page($request->user(), $request->validated('page', 1)));
    }

    public function open(MessageRequest $request, OpenConversation $open): JsonResponse
    {
        return response()->json(['publicId' => $open->execute($request->user(), $request->validated('kind'), $request->validated('context'))]);
    }

    public function history(MessageRequest $request, ConversationInbox $inbox, string $publicId): JsonResponse
    {
        return response()->json($inbox->history($request->user(), $publicId, $request->validated('before'), $request->validated('after')));
    }

    public function send(MessageRequest $request, SendMessage $send, string $publicId): JsonResponse
    {
        $id = $send->execute($request->user(), $publicId, $request->validated('operationId'), $request->validated('body') ?? '', $request->validated('attachments', []));

        return response()->json(compact('id'));
    }

    public function read(MessageRequest $request, MarkConversationRead $read, string $publicId): JsonResponse
    {
        return response()->json(['readThrough' => $read->execute($request->user(), $publicId, $request->validated('message'))]);
    }

    public function upload(MessageRequest $request, UploadAttachment $upload, string $publicId): JsonResponse
    {
        return response()->json($upload->execute($request->user(), $publicId, $request->validated('file')));
    }

    public function download(MessageRequest $request, Attachments $files, string $publicId, string $attachment): Response
    {
        return response($files->download($request->user(), $publicId, $attachment), 200, [
            'Content-Type' => 'image/jpeg', 'Content-Disposition' => 'attachment; filename="attachment.jpg"',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
